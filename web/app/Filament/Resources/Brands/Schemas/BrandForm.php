<?php

namespace App\Filament\Resources\Brands\Schemas;

use App\Filament\Support\Fields;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class BrandForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Fields::name(label: 'Tên thương hiệu'),
                Fields::slug()->unique(ignoreRecord: true),
                Fields::image('logo_path', 'Logo', 'brands')->columnSpanFull(),
                Textarea::make('description')->label('Giới thiệu')->rows(4)->maxLength(5000)->columnSpanFull(),
                TextInput::make('sort_order')->label('Thứ tự')->integer()->minValue(0)->maxValue(65535)->default(0)->required(),
                Toggle::make('is_active')->label('Đang hiển thị')->default(true)->inline(false),
            ]);
    }
}
