<?php

namespace App\Support;

use App\Enums\FooterGroup;
use App\Enums\NavGroup;
use App\Models\Category;
use App\Models\Page;
use App\Support\Cache\PageCacheVersion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Menu data of the storefront layout: the mega menu (root categories grouped by
 * industry, their children, and the rental landings) and the footer link columns
 * (CMS pages by footer group).
 *
 * Everything is returned as plain arrays, built with two queries and cached per
 * {@see PageCacheVersion}: a change to a category or a page shows up at once, a
 * cache hit costs no query. Reading never throws: with empty or missing tables
 * (fresh install) the groups are simply empty, and such a failed read is not cached.
 *
 * {@see self::fallback()} is the static variant for pages that must render without
 * a database (500 / 503).
 */
final class Navigation
{
    public const CACHE_PREFIX = 'kernel:navigation:v';

    /**
     * Key of the rental group next to the two NavGroup values.
     */
    public const GROUP_RENTAL = 'rental';

    private const MEMO = 'kernel.navigation.memo';

    private const GROUP_ICONS = [
        'health' => 'heroicon-o-heart',
        'industrial' => 'heroicon-o-cog-8-tooth',
        self::GROUP_RENTAL => 'heroicon-o-calendar-days',
    ];

    private const RENTAL_LABEL = 'Dịch vụ cho thuê';

    /**
     * Links next to the category menu (fixed routes, docs/ARCHITECTURE.md §3).
     *
     * @var list<array{name: string, url: string, icon: string}>
     */
    private const SECONDARY_LINKS = [
        ['name' => 'Showroom', 'url' => '/cua-hang', 'icon' => 'heroicon-o-map-pin'],
        ['name' => 'Tin tức', 'url' => '/tin-tuc', 'icon' => 'heroicon-o-newspaper'],
        ['name' => 'Báo giá doanh nghiệp', 'url' => '/bao-gia', 'icon' => 'heroicon-o-document-text'],
        ['name' => 'Tra cứu đơn hàng', 'url' => '/tra-cuu-don-hang', 'icon' => 'heroicon-o-truck'],
    ];

    /**
     * Categories of the static fallback: the ones the brand has always had.
     *
     * @var list<array{name: string, url: string, icon: string}>
     */
    private const FALLBACK_CATEGORIES = [
        ['name' => 'Ghế massage', 'url' => '/ghe-massage', 'icon' => 'heroicon-o-sparkles'],
        ['name' => 'Máy chạy bộ', 'url' => '/may-chay-bo', 'icon' => 'heroicon-o-bolt'],
        ['name' => 'Xe đạp tập', 'url' => '/xe-dap-tap', 'icon' => 'heroicon-o-arrow-path'],
        ['name' => 'Máy massage', 'url' => '/may-massage', 'icon' => 'heroicon-o-hand-raised'],
        ['name' => 'Phòng xông hơi', 'url' => '/phong-xong-hoi', 'icon' => 'heroicon-o-fire'],
        ['name' => 'Thiết bị hỗ trợ', 'url' => '/thiet-bi-ho-tro', 'icon' => 'heroicon-o-lifebuoy'],
        ['name' => 'Máy làm đá', 'url' => '/may-lam-da', 'icon' => 'heroicon-o-cube'],
        ['name' => 'Xe nâng điện', 'url' => '/xe-nang-dien', 'icon' => 'heroicon-o-truck'],
        ['name' => 'Pin xe nâng', 'url' => '/pin-xe-nang', 'icon' => 'heroicon-o-battery-100'],
    ];

    /**
     * The whole navigation:
     *
     *     [
     *         'groups' => [                      // only groups that have items
     *             ['key' => 'health', 'label' => 'Chăm sóc sức khoẻ', 'icon' => 'heroicon-o-heart', 'items' => [
     *                 ['name' => 'Ghế massage', 'url' => '/ghe-massage', 'icon' => 'heroicon-o-…', 'children' => [
     *                     ['name' => 'Ghế massage cao cấp', 'url' => '/ghe-massage/ghe-massage-cao-cap'],
     *                 ]],
     *             ]],
     *             ['key' => 'industrial', …],
     *             ['key' => 'rental', 'label' => 'Dịch vụ cho thuê', 'items' => [['name' => 'Thuê xe nâng điện', 'url' => '/thue-xe-nang-dien', …]]],
     *         ],
     *         'footer' => ['policy' => ['label' => 'Chính sách', 'links' => [['name' => …, 'url' => …]]], 'guide' => …, 'about' => …],
     *     ]
     *
     * @return array{groups: list<array<string, mixed>>, footer: array<string, array{label: string, links: list<array{name: string, url: string}>}>}
     */
    public static function get(): array
    {
        $version = PageCacheVersion::current();
        $app = app();

        if ($app->bound(self::MEMO)) {
            $memo = $app->make(self::MEMO);

            if (is_array($memo) && ($memo['version'] ?? null) === $version) {
                return $memo['data'];
            }
        }

        $data = self::cached($version) ?? self::emptyData();

        $app->instance(self::MEMO, ['version' => $version, 'data' => $data]);

        return $data;
    }

    /**
     * Mega-menu groups (health, industrial, rental) that have at least one item.
     *
     * @return list<array<string, mixed>>
     */
    public static function menu(): array
    {
        return self::get()['groups'];
    }

    /**
     * One group of the menu by key (`health`, `industrial`, `rental`), or null when it is empty.
     *
     * @return array<string, mixed>|null
     */
    public static function group(string $key): ?array
    {
        foreach (self::menu() as $group) {
            if ($group['key'] === $key) {
                return $group;
            }
        }

        return null;
    }

    /**
     * Root categories of the menu in display order (health first), without the rental landings.
     *
     * @return list<array<string, mixed>>
     */
    public static function categories(): array
    {
        return self::categoriesOf(self::menu());
    }

    /**
     * Footer link columns keyed by FooterGroup value; a column may have no links.
     *
     * @return array<string, array{label: string, links: list<array{name: string, url: string}>}>
     */
    public static function footer(): array
    {
        return self::get()['footer'];
    }

    /**
     * @return list<array{name: string, url: string, icon: string}>
     */
    public static function secondaryLinks(): array
    {
        return self::SECONDARY_LINKS;
    }

    /**
     * Static navigation for pages that must not touch the database or the cache.
     *
     * @return array{groups: list<array<string, mixed>>, footer: array<string, array{label: string, links: list<array{name: string, url: string}>}>}
     */
    public static function fallback(): array
    {
        $data = self::emptyData();

        $data['groups'][] = [
            'key' => NavGroup::Health->value,
            'label' => NavGroup::Health->label(),
            'icon' => self::GROUP_ICONS[NavGroup::Health->value],
            'items' => array_map(
                static fn (array $category): array => $category + ['children' => []],
                self::FALLBACK_CATEGORIES,
            ),
        ];

        return $data;
    }

    /**
     * Root categories of any navigation array ({@see self::get()} or {@see self::fallback()}).
     *
     * @param  list<array<string, mixed>>  $groups
     * @return list<array<string, mixed>>
     */
    public static function categoriesOf(array $groups): array
    {
        $categories = [];

        foreach ($groups as $group) {
            if (($group['key'] ?? null) === self::GROUP_RENTAL) {
                continue;
            }

            foreach ($group['items'] ?? [] as $item) {
                $categories[] = $item;
            }
        }

        return $categories;
    }

    /**
     * Drop the cached navigation of the current page-cache version (after a bulk
     * query-builder write; model saves bump the version by themselves).
     */
    public static function flush(): void
    {
        app()->forgetInstance(self::MEMO);

        try {
            Cache::forget(self::CACHE_PREFIX.PageCacheVersion::current());
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @return array{groups: list<array<string, mixed>>, footer: array<string, mixed>}|null null when the data could not be loaded
     */
    private static function cached(int $version): ?array
    {
        $key = self::CACHE_PREFIX.$version;
        $usable = true;

        try {
            $cached = Cache::get($key);

            if (is_array($cached) && isset($cached['groups'], $cached['footer'])) {
                return $cached;
            }
        } catch (Throwable) {
            // Cache store down: build from the database, uncached.
            $usable = false;
        }

        $data = self::load();

        if ($data !== null && $usable) {
            try {
                Cache::put($key, $data, max(60, (int) config('kernel.map_ttl', 3600)));
            } catch (Throwable) {
                // Served uncached.
            }
        }

        return $data;
    }

    /**
     * @return array{groups: list<array<string, mixed>>, footer: array<string, mixed>}|null
     */
    private static function load(): ?array
    {
        try {
            return [
                'groups' => self::loadGroups(),
                'footer' => self::loadFooter(),
            ];
        } catch (Throwable) {
            // No database or tables not migrated yet: the layout renders without a menu.
            return null;
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function loadGroups(): array
    {
        $rows = Category::query()
            ->toBase()
            ->where('is_active', true)
            ->where('show_in_menu', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'parent_id', 'name', 'slug', 'nav_group', 'icon', 'rental_slug', 'rental_name']);

        $roots = $rows->whereNull('parent_id');
        $children = $rows->whereNotNull('parent_id')->groupBy('parent_id');

        $items = [];
        $rentals = [];

        foreach ($roots as $root) {
            $group = NavGroup::tryFrom((string) $root->nav_group) ?? NavGroup::Health;
            $icon = self::icon($root->icon, $group->value);

            $items[$group->value][] = [
                'name' => (string) $root->name,
                'url' => '/'.$root->slug,
                'icon' => $icon,
                'children' => collect($children->get($root->id, []))
                    ->map(static fn (object $child): array => [
                        'name' => (string) $child->name,
                        'url' => '/'.$root->slug.'/'.$child->slug,
                    ])
                    ->values()
                    ->all(),
            ];

            if (filled($root->rental_slug)) {
                $rentals[] = [
                    'name' => filled($root->rental_name) ? (string) $root->rental_name : 'Thuê '.Str::lcfirst((string) $root->name),
                    'url' => '/'.$root->rental_slug,
                    'icon' => $icon,
                    'children' => [],
                ];
            }
        }

        $groups = [];

        foreach (NavGroup::cases() as $group) {
            if (! empty($items[$group->value])) {
                $groups[] = [
                    'key' => $group->value,
                    'label' => $group->label(),
                    'icon' => self::GROUP_ICONS[$group->value],
                    'items' => $items[$group->value],
                ];
            }
        }

        if ($rentals !== []) {
            $groups[] = [
                'key' => self::GROUP_RENTAL,
                'label' => self::RENTAL_LABEL,
                'icon' => self::GROUP_ICONS[self::GROUP_RENTAL],
                'items' => $rentals,
            ];
        }

        return $groups;
    }

    /**
     * @return array<string, array{label: string, links: list<array{name: string, url: string}>}>
     */
    private static function loadFooter(): array
    {
        $footer = self::emptyData()['footer'];

        $pages = Page::query()
            ->toBase()
            ->where('is_active', true)
            ->whereNotNull('footer_group')
            ->orderBy('sort_order')
            ->orderBy('title')
            ->orderBy('id')
            ->get(['title', 'slug', 'footer_group']);

        foreach ($pages as $page) {
            if (isset($footer[$page->footer_group])) {
                $footer[$page->footer_group]['links'][] = [
                    'name' => (string) $page->title,
                    'url' => '/'.$page->slug,
                ];
            }
        }

        return $footer;
    }

    /**
     * @return array{groups: list<array<string, mixed>>, footer: array<string, array{label: string, links: list<array{name: string, url: string}>}>}
     */
    private static function emptyData(): array
    {
        $footer = [];

        foreach (FooterGroup::cases() as $group) {
            $footer[$group->value] = ['label' => $group->label(), 'links' => []];
        }

        return ['groups' => [], 'footer' => $footer];
    }

    /**
     * The category's own heroicon name when it looks like one, else the icon of its group.
     */
    private static function icon(mixed $icon, string $group): string
    {
        $icon = is_string($icon) ? trim($icon) : '';

        return preg_match('/^heroicon-[a-z]-[a-z0-9-]+$/', $icon) === 1 ? $icon : self::GROUP_ICONS[$group];
    }
}
