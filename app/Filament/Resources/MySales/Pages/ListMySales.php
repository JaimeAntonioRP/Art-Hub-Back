<?php

namespace App\Filament\Resources\MySales\Pages;

use App\Filament\Resources\MySales\MySaleResource;
use Filament\Resources\Pages\ListRecords;

class ListMySales extends ListRecords
{
    protected static string $resource = MySaleResource::class;
}
