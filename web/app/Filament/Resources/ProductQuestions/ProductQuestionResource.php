<?php

namespace App\Filament\Resources\ProductQuestions;

use App\Filament\Resources\ProductQuestions\Pages\ManageProductQuestions;
use App\Filament\Resources\ProductQuestions\Schemas\ProductQuestionForm;
use App\Filament\Resources\ProductQuestions\Tables\ProductQuestionsTable;
use App\Filament\Support\SentenceCaseTitles;
use App\Models\ProductQuestion;
use App\Providers\Filament\AdminPanelProvider;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ProductQuestionResource extends Resource
{
    use SentenceCaseTitles;

    protected static ?string $model = ProductQuestion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static string|UnitEnum|null $navigationGroup = AdminPanelProvider::GROUP_CATALOG;

    protected static ?int $navigationSort = 80;

    protected static ?string $modelLabel = 'hỏi đáp';

    protected static ?string $pluralModelLabel = 'hỏi đáp';

    protected static ?string $navigationLabel = 'Hỏi đáp';

    protected static ?string $slug = 'product-questions';

    public static function form(Schema $schema): Schema
    {
        return ProductQuestionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProductQuestionsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['product', 'parent'])->withCount('replies');
    }

    /**
     * Customer questions and answers waiting for moderation.
     */
    public static function getNavigationBadge(): ?string
    {
        $pending = ProductQuestion::query()->where('is_approved', false)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Câu hỏi chờ duyệt';
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageProductQuestions::route('/'),
        ];
    }
}
