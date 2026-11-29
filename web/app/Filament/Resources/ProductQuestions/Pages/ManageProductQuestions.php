<?php

namespace App\Filament\Resources\ProductQuestions\Pages;

use App\Filament\Resources\ProductQuestions\ProductQuestionResource;
use Filament\Resources\Pages\ManageRecords;

/**
 * Questions come from the storefront; staff moderate them and answer as the shop.
 */
class ManageProductQuestions extends ManageRecords
{
    protected static string $resource = ProductQuestionResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
