<?php

namespace App\Filament\Resources\ProductQuestions\Tables;

use App\Models\ProductQuestion;
use App\Support\Settings;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ProductQuestionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('product.name')->label('Sản phẩm')->searchable()->sortable()->wrap()->limit(60),
                TextColumn::make('kind')
                    ->label('Loại')
                    ->badge()
                    ->state(static fn (ProductQuestion $record): string => match (true) {
                        $record->parent_id === null => 'Câu hỏi',
                        $record->is_staff => 'Cửa hàng trả lời',
                        default => 'Khách trả lời',
                    })
                    ->color(static fn (string $state): string => match ($state) {
                        'Câu hỏi' => 'info',
                        'Cửa hàng trả lời' => 'primary',
                        default => 'gray',
                    }),
                TextColumn::make('content')
                    ->label('Nội dung')
                    ->description(static fn (ProductQuestion $record): ?string => $record->parent !== null
                        ? 'Trả lời: '.str($record->parent->content)->limit(80)
                        : null)
                    ->searchable()
                    ->limit(140)
                    ->wrap(),
                TextColumn::make('author_name')
                    ->label('Người gửi')
                    ->description(static fn (ProductQuestion $record): ?string => $record->phone)
                    ->searchable(['author_name', 'phone', 'email']),
                TextColumn::make('replies_count')->label('Trả lời')->alignEnd()->sortable(),
                TextColumn::make('is_approved')
                    ->label('Trạng thái')
                    ->badge()
                    ->formatStateUsing(static fn (bool $state): string => $state ? 'Đã duyệt' : 'Chờ duyệt')
                    ->color(static fn (bool $state): string => $state ? 'success' : 'warning')
                    ->sortable(),
                TextColumn::make('created_at')->label('Ngày gửi')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_approved')
                    ->label('Trạng thái')
                    ->trueLabel('Đã duyệt')
                    ->falseLabel('Chờ duyệt'),
                SelectFilter::make('kind')
                    ->label('Loại')
                    ->options([
                        'question' => 'Câu hỏi',
                        'unanswered' => 'Câu hỏi chưa có trả lời',
                        'customer' => 'Khách trả lời',
                        'staff' => 'Cửa hàng trả lời',
                    ])
                    ->query(static fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'question' => $query->whereNull('parent_id'),
                        'unanswered' => $query->whereNull('parent_id')->whereDoesntHave('replies'),
                        'customer' => $query->whereNotNull('parent_id')->where('is_staff', false),
                        'staff' => $query->whereNotNull('parent_id')->where('is_staff', true),
                        default => $query,
                    }),
                SelectFilter::make('product_id')->label('Sản phẩm')->relationship('product', 'name')->searchable(),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Duyệt')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->authorize('update')
                    ->visible(static fn (ProductQuestion $record): bool => ! $record->is_approved)
                    ->action(static function (ProductQuestion $record, Action $action): void {
                        $record->update(['is_approved' => true]);
                        $action->success();
                    })
                    ->successNotificationTitle('Đã duyệt'),
                Action::make('reject')
                    ->label('Ẩn')
                    ->icon(Heroicon::OutlinedEyeSlash)
                    ->color('gray')
                    ->authorize('update')
                    ->visible(static fn (ProductQuestion $record): bool => $record->is_approved)
                    ->requiresConfirmation()
                    ->action(static function (ProductQuestion $record, Action $action): void {
                        $record->update(['is_approved' => false]);
                        $action->success();
                    })
                    ->successNotificationTitle('Đã ẩn'),
                Action::make('answer')
                    ->label('Trả lời')
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->authorize('update')
                    ->visible(static fn (ProductQuestion $record): bool => $record->parent_id === null)
                    ->modalHeading(static fn (ProductQuestion $record): string => 'Trả lời: '.str($record->content)->limit(80))
                    ->schema([
                        Textarea::make('content')->label('Câu trả lời của cửa hàng')->required()->minLength(2)->maxLength(5000)->rows(5),
                        Toggle::make('approve_question')
                            ->label('Đồng thời duyệt câu hỏi')
                            ->default(true)
                            ->visible(static fn (ProductQuestion $record): bool => ! $record->is_approved),
                    ])
                    ->modalSubmitActionLabel('Gửi trả lời')
                    ->action(static function (ProductQuestion $record, array $data, Action $action): void {
                        self::answer($record, (string) $data['content'], (bool) ($data['approve_question'] ?? false));
                        $action->success();
                    })
                    ->successNotificationTitle('Đã đăng câu trả lời'),
                ActionGroup::make([
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    self::statusBulkAction('approveSelected', 'Duyệt các mục đã chọn', Heroicon::OutlinedCheck, true),
                    self::statusBulkAction('rejectSelected', 'Ẩn các mục đã chọn', Heroicon::OutlinedEyeSlash, false),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Publish a staff answer (an approved child row) under a question.
     */
    public static function answer(ProductQuestion $question, string $content, bool $approveQuestion): ProductQuestion
    {
        return DB::transaction(static function () use ($question, $content, $approveQuestion): ProductQuestion {
            if ($approveQuestion && ! $question->is_approved) {
                $question->update(['is_approved' => true]);
            }

            return $question->replies()->create([
                'product_id' => $question->product_id,
                // Public answers carry the shop name, never the staff member's name.
                'author_name' => (string) Settings::get('site.name', 'Toshiko'),
                'content' => trim($content),
                'is_approved' => true,
                'is_staff' => true,
            ]);
        });
    }

    private static function statusBulkAction(string $name, string $label, Heroicon $icon, bool $approved): BulkAction
    {
        return BulkAction::make($name)
            ->label($label)
            ->icon($icon)
            ->authorize('update')
            ->requiresConfirmation()
            ->deselectRecordsAfterCompletion()
            ->successNotificationTitle('Đã cập nhật các mục đã chọn')
            ->action(static function (Collection $records, BulkAction $action) use ($approved): void {
                $records->each(static fn (ProductQuestion $question) => $question->update(['is_approved' => $approved]));
                $action->success();
            });
    }
}
