<?php

namespace App\Filament\Resources\Content;

use App\Filament\Support\Fields;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Support\Routing\SlugResolver;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;

/**
 * Field builders and slug rules shared by the content resources.
 */
final class ContentFields
{
    /**
     * FAQ repeater storing `[{q, a}]`.
     */
    public static function faqs(string $name = 'faqs', string $label = 'Câu hỏi thường gặp'): Repeater
    {
        return Repeater::make($name)
            ->label($label)
            ->defaultItems(0)
            ->reorderable()
            ->addActionLabel('Thêm câu hỏi')
            ->itemLabel(static fn (array $state): ?string => $state['q'] ?? null)
            ->schema([
                TextInput::make('q')->label('Câu hỏi')->required()->maxLength(500),
                Textarea::make('a')->label('Trả lời')->required()->rows(3)->maxLength(5000),
            ])
            ->columnSpanFull();
    }

    /**
     * Slug shared by posts and post categories (both live under /tin-tuc/{slug}, a
     * category wins over a post): unique within its own table and not used by the other.
     */
    public static function blogSlug(string $other): TextInput
    {
        return Fields::slug()
            ->unique(ignoreRecord: true)
            ->rule(static fn () => Fields::rule(static function (string $slug) use ($other): ?string {
                $taken = $other === 'category'
                    ? PostCategory::query()->where('slug', $slug)->exists()
                    : Post::query()->where('slug', $slug)->exists();

                return $taken
                    ? ($other === 'category' ? 'Đường dẫn này đã là một chuyên mục tin tức.' : 'Đường dẫn này đã là một bài viết.')
                    : null;
            }));
    }

    /**
     * Root-level slug of a CMS page: not reserved, not a category / rental landing / other page.
     */
    public static function pageSlug(): TextInput
    {
        return Fields::slug()
            ->required()
            ->helperText('Địa chỉ trang: /duong-dan. Không trùng danh mục, trang thuê hay đường dẫn hệ thống.')
            ->unique(ignoreRecord: true)
            ->rule(static fn (?Model $record) => Fields::rule(
                static fn (string $slug): ?string => app(SlugResolver::class)->isRootSlugTaken($slug, $record instanceof Page ? $record : null)
                    ? 'Đường dẫn này đã được dùng bởi danh mục, trang khác hoặc là đường dẫn hệ thống.'
                    : null,
            ));
    }
}
