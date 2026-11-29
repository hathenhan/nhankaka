<?php

namespace App\Filament\Resources\Sales\Payments\Pages;

use App\Filament\Resources\Sales\Payments\PaymentResource;
use Filament\Resources\Pages\ListRecords;

class ListPayments extends ListRecords
{
    protected static string $resource = PaymentResource::class;
}
