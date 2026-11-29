<?php

namespace App\Filament\Resources\Sales\Customers\Pages;

use App\Filament\Resources\Sales\Customers\CustomerResource;
use Filament\Resources\Pages\ListRecords;

class ListCustomers extends ListRecords
{
    protected static string $resource = CustomerResource::class;
}
