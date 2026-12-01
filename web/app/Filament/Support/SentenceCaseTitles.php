<?php

namespace App\Filament\Support;

use Illuminate\Support\Str;

/**
 * Filament title-cases model labels in page titles and breadcrumbs ("Sản Phẩm", "Tạo Danh Mục"),
 * which is wrong for Vietnamese: only the first letter is capitalised. Use this trait in every
 * resource (a test enforces it).
 *
 * Filament's own switch (`Resource::titleCaseModelLabel(false)`) is not enough: it returns the
 * label untouched, so the list title and breadcrumb would read "đơn hàng" (labels are lower case
 * because they are also used inside sentences: "Tạo đơn hàng"). The prebuilt actions title-case
 * their modal headings on their own; SentenceCaseActions handles those for the whole panel.
 */
trait SentenceCaseTitles
{
    /** "Tạo :label" / "Chỉnh sửa :label": the label stays lower case inside a sentence. */
    public static function getTitleCaseModelLabel(): string
    {
        return static::getModelLabel();
    }

    /** List page title and breadcrumb: first letter only. */
    public static function getTitleCasePluralModelLabel(): string
    {
        return Str::ucfirst(static::getPluralModelLabel());
    }
}
