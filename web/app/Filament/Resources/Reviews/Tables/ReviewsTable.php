<?php

namespace App\Filament\Resources\Reviews\Tables;

use App\Filament\Resources\Reviews\Schemas\ReviewForm;
use App\Models\Review;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Review moderation. Every status change is saved through the model, so the
 * product rating (rating_avg / rating_count) and the page cache follow.
 */
class ReviewsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('product.name')->label('Sản phẩm')->searchable()->sortable()->wrap()->limit(60),
                TextColumn::make('author_name')
                    ->label('Người đánh giá')
                    ->description(static fn (Review $record): ?string => $record->phone)
                    ->searchable(['author_name', 'phone', 'email']),
                TextColumn::make('rating')
                    ->label('Sao')
                    ->formatStateUsing(static fn (int $state): string => str_repeat('★', $state).str_repeat('☆', Review::MAX_RATING - $state))
                    ->color(static fn (int $state): string => $state >= 4 ? 'success' : ($state === 3 ? 'warning' : 'danger'))
                    ->sortable(),
                TextColumn::make('content')->label('Nội dung')->searchable()->limit(120)->wrap(),
                IconColumn::make('is_verified_purchase')->label('Đã mua')->boolean()->toggleable(),
                TextColumn::make('is_approved')
                    ->label('Trạng thái')
                    ->badge()
                    ->formatStateUsing(static fn (bool $state): string => $state ? 'Đã duyệt' : 'Chờ duyệt')
                    ->color(static fn (bool $state): string => $state ? 'success' : 'warning')
                    ->sortable(),
                IconColumn::make('admin_reply')
                    ->label('Đã trả lời')
                    ->state(static fn (Review $record): bool => filled($record->admin_reply))
                    ->boolean()
                    ->toggleable(),
                TextColumn::make('created_at')->label('Ngày gửi')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_approved')
                    ->label('Trạng thái')
                    ->trueLabel('Đã duyệt')
                    ->falseLabel('Chờ duyệt'),
                SelectFilter::make('rating')
                    ->label('Số sao')
                    ->options(array_combine(range(5, 1), array_map(static fn (int $stars): string => $stars.' sao', range(5, 1)))),
                SelectFilter::make('product_id')->label('Sản phẩm')->relationship('product', 'name')->searchable(),
                TernaryFilter::make('replied')
                    ->label('Phản hồi')
                    ->trueLabel('Đã trả lời')
                    ->falseLabel('Chưa trả lời')
                    ->queries(
                        true: static fn (Builder $query): Builder => $query->whereNotNull('admin_reply'),
                        false: static fn (Builder $query): Builder => $query->whereNull('admin_reply'),
                    ),
                TernaryFilter::make('is_verified_purchase')->label('Đã mua hàng'),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Duyệt')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->authorize('update')
                    ->visible(static fn (Review $record): bool => ! $record->is_approved)
                    ->action(static function (Review $record, Action $action): void {
                        $record->update(['is_approved' => true]);
                        $action->success();
                    })
                    ->successNotificationTitle('Đã duyệt đánh giá'),
                Action::make('reject')
                    ->label('Ẩn')
                    ->icon(Heroicon::OutlinedEyeSlash)
                    ->color('gray')
                    ->authorize('update')
                    ->visible(static fn (Review $record): bool => $record->is_approved)
                    ->requiresConfirmation()
                    ->modalHeading('Ẩn đánh giá khỏi trang sản phẩm?')
                    ->action(static function (Review $record, Action $action): void {
                        $record->update(['is_approved' => false]);
                        $action->success();
                    })
                    ->successNotificationTitle('Đã ẩn đánh giá'),
                Action::make('reply')
                    ->label('Trả lời')
                    ->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
                    ->authorize('update')
                    ->fillForm(static fn (Review $record): array => ['admin_reply' => $record->admin_reply])
                    ->schema([
                        Textarea::make('admin_reply')->label('Phản hồi của cửa hàng')->required()->maxLength(5000)->rows(5),
                    ])
                    ->modalSubmitActionLabel('Lưu phản hồi')
                    ->action(static function (Review $record, array $data, Action $action): void {
                        $record->update(ReviewForm::stampReply($record, ['admin_reply' => $data['admin_reply']]));
                        $action->success();
                    })
                    ->successNotificationTitle('Đã lưu phản hồi'),
                ActionGroup::make([
                    EditAction::make()->mutateDataUsing(static fn (Review $record, array $data): array => ReviewForm::stampReply($record, $data)),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    self::statusBulkAction('approveSelected', 'Duyệt các đánh giá đã chọn', Heroicon::OutlinedCheck, true),
                    self::statusBulkAction('rejectSelected', 'Ẩn các đánh giá đã chọn', Heroicon::OutlinedEyeSlash, false),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    private static function statusBulkAction(string $name, string $label, Heroicon $icon, bool $approved): BulkAction
    {
        return BulkAction::make($name)
            ->label($label)
            ->icon($icon)
            ->authorize('update')
            ->requiresConfirmation()
            ->deselectRecordsAfterCompletion()
            ->successNotificationTitle('Đã cập nhật các đánh giá đã chọn')
            // One save per review so each product rating is recalculated.
            ->action(static function (Collection $records, BulkAction $action) use ($approved): void {
                $records->each(static fn (Review $review) => $review->update(['is_approved' => $approved]));
                $action->success();
            });
    }
}
