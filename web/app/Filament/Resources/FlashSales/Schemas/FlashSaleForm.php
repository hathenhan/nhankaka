<?php

namespace App\Filament\Resources\FlashSales\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class FlashSaleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Chương trình')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('name')->label('Tên chương trình')->placeholder('Flash sale cuối tuần')->required()->maxLength(255)->columnSpanFull(),
                    DateTimePicker::make('starts_at')->label('Bắt đầu')->seconds(false)->native(false)->displayFormat('d/m/Y H:i')->required(),
                    DateTimePicker::make('ends_at')
                        ->label('Kết thúc')
                        ->seconds(false)
                        ->native(false)
                        ->displayFormat('d/m/Y H:i')
                        ->required()
                        ->after('starts_at')
                        ->validationMessages(['after' => 'Thời điểm kết thúc phải sau thời điểm bắt đầu.']),
                    Toggle::make('is_active')->label('Đang bật')->default(true)->inline(false),
                ]),
        ]);
    }
}
