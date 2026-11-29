<?php

namespace App\Filament\Resources\Reviews\Schemas;

use App\Models\Review;
use App\Support\Media\ImageUrl;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

/**
 * Moderation form: staff may correct the text, approve and reply; the product and
 * the author's contact details stay as the customer sent them.
 */
class ReviewForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextEntry::make('product.name')->label('Sản phẩm')->columnSpanFull(),
                TextInput::make('author_name')->label('Người đánh giá')->required()->maxLength(255),
                Select::make('rating')
                    ->label('Số sao')
                    ->options(array_combine(
                        range(Review::MAX_RATING, Review::MIN_RATING),
                        array_map(static fn (int $stars): string => str_repeat('★', $stars).' ('.$stars.')', range(Review::MAX_RATING, Review::MIN_RATING)),
                    ))
                    ->required(),
                TextEntry::make('phone')->label('Số điện thoại')->placeholder('—'),
                TextEntry::make('email')->label('Email')->placeholder('—'),
                ImageEntry::make('images')
                    ->label('Ảnh khách gửi')
                    ->state(static fn (Review $record): array => array_map(static fn (string $path): string => url(ImageUrl::for($path, 240)), array_filter((array) $record->images, 'is_string')))
                    ->imageHeight(80)
                    ->visible(static fn (?Review $record): bool => filled($record?->images))->columnSpanFull(),
                Textarea::make('content')->label('Nội dung')->required()->minLength(15)->maxLength(5000)->rows(5)->columnSpanFull(),
                Textarea::make('admin_reply')->label('Phản hồi của cửa hàng')->maxLength(5000)->rows(4)->columnSpanFull(),
                Toggle::make('is_approved')->label('Đã duyệt (hiển thị trên web)')->inline(false),
                Toggle::make('is_verified_purchase')->label('Đã mua hàng')->inline(false),
            ]);
    }

    /**
     * Stamp the reply time when the reply text changes.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function stampReply(Review $record, array $data): array
    {
        if (array_key_exists('admin_reply', $data)) {
            $reply = trim((string) $data['admin_reply']);
            $data['admin_reply'] = $reply === '' ? null : $reply;

            if ($data['admin_reply'] !== $record->admin_reply) {
                $data['replied_at'] = $data['admin_reply'] === null ? null : now();
            }
        }

        return $data;
    }
}
