<?php

namespace App\Filament\Resources\ProductQuestions\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

/**
 * Moderation form: staff may correct the wording and approve; product, thread
 * and contact details stay as sent.
 */
class ProductQuestionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextEntry::make('product.name')->label('Sản phẩm')->columnSpanFull(),
                TextEntry::make('parent.content')->label('Trả lời cho câu hỏi')->visible(static fn (mixed $state): bool => filled($state))->columnSpanFull(),
                TextInput::make('author_name')->label('Người gửi')->required()->maxLength(255),
                TextEntry::make('phone')->label('Số điện thoại')->placeholder('—'),
                Textarea::make('content')->label('Nội dung')->required()->minLength(2)->maxLength(5000)->rows(5)->columnSpanFull(),
                Toggle::make('is_approved')->label('Đã duyệt (hiển thị trên web)')->inline(false),
            ]);
    }
}
