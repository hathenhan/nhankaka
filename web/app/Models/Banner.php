<?php

namespace App\Models;

use App\Enums\BannerPlacement;
use App\Models\Concerns\BustsPageCache;
use Carbon\CarbonInterface;
use Database\Factories\BannerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Promotional image in one of the fixed placements, optionally scheduled and,
 * for `category_top`, tied to a category.
 */
class Banner extends Model
{
    /** @use HasFactory<BannerFactory> */
    use BustsPageCache, HasFactory;

    protected $fillable = [
        'placement',
        'title',
        'subtitle',
        'image_path',
        'mobile_image_path',
        'link_url',
        'category_id',
        'starts_at',
        'ends_at',
        'is_active',
        'sort_order',
    ];

    protected $attributes = [
        'is_active' => true,
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'placement' => BannerPlacement::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Banners to show now: switched on, inside their time window (`ends_at`
     * exclusive), optionally limited to one placement, in display order.
     */
    public function scopeActive(Builder $query, BannerPlacement|string|null $placement = null, ?CarbonInterface $now = null): void
    {
        $now ??= now();
        $startsAt = $query->qualifyColumn('starts_at');
        $endsAt = $query->qualifyColumn('ends_at');

        if ($placement !== null) {
            $query->where(
                $query->qualifyColumn('placement'),
                $placement instanceof BannerPlacement ? $placement->value : $placement,
            );
        }

        $query->where($query->qualifyColumn('is_active'), true)
            ->where(static function (Builder $query) use ($startsAt, $now): void {
                $query->whereNull($startsAt)->orWhere($startsAt, '<=', $now);
            })
            ->where(static function (Builder $query) use ($endsAt, $now): void {
                $query->whereNull($endsAt)->orWhere($endsAt, '>', $now);
            })
            ->orderBy($query->qualifyColumn('sort_order'))
            ->orderBy($query->qualifyColumn('id'));
    }

    public function isActiveAt(?CarbonInterface $now = null): bool
    {
        $now ??= now();

        return $this->is_active
            && ($this->starts_at === null || $this->starts_at->lte($now))
            && ($this->ends_at === null || $this->ends_at->gt($now));
    }
}
