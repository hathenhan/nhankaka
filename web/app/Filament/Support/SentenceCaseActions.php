<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Actions\AssociateAction;
use Filament\Actions\AttachAction;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\DetachBulkAction;
use Filament\Actions\DissociateBulkAction;
use Filament\Actions\ExportAction;
use Filament\Actions\ExportBulkAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\ImportAction;
use Filament\Actions\RestoreBulkAction;

/**
 * The prebuilt Filament actions title-case the model label in their modal heading
 * (`Str::ucwords()`: "Tạo Thương Hiệu", "Xóa các mục Mã Giảm Giá đã chọn"), with no
 * switch on the action. Resources fix their own titles with SentenceCaseTitles; this
 * gives the same modal headings back with the label as written ("Tạo thương hiệu").
 *
 * Registered once by AdminPanelProvider::boot(). It runs right after each action's
 * setUp(), so a heading set on an action in a resource still wins.
 */
final class SentenceCaseActions
{
    /**
     * Action class => [translation key of its modal heading, plural label?].
     *
     * @var array<class-string<Action>, array{string, bool}>
     */
    private const HEADINGS = [
        CreateAction::class => ['filament-actions::create.single.modal.heading', false],
        AssociateAction::class => ['filament-actions::associate.single.modal.heading', false],
        AttachAction::class => ['filament-actions::attach.single.modal.heading', false],
        DeleteBulkAction::class => ['filament-actions::delete.multiple.modal.heading', true],
        ForceDeleteBulkAction::class => ['filament-actions::force-delete.multiple.modal.heading', true],
        RestoreBulkAction::class => ['filament-actions::restore.multiple.modal.heading', true],
        DetachBulkAction::class => ['filament-actions::detach.multiple.modal.heading', true],
        DissociateBulkAction::class => ['filament-actions::dissociate.multiple.modal.heading', true],
        ExportAction::class => ['filament-actions::export.modal.heading', true],
        ExportBulkAction::class => ['filament-actions::export.modal.heading', true],
        ImportAction::class => ['filament-actions::import.modal.heading', true],
    ];

    public static function register(): void
    {
        foreach (self::HEADINGS as $class => [$key, $plural]) {
            $class::configureUsing(static function (Action $action) use ($key, $plural): void {
                $action->modalHeading(static fn (Action $action): string => __($key, [
                    'label' => $plural ? $action->getPluralModelLabel() : $action->getModelLabel(),
                ]));
            });
        }
    }
}
