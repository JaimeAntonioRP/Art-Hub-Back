<?php

namespace App\Filament\Resources\MyOrders\Pages;

use App\Filament\Resources\MyOrders\MyOrderResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListMyOrders extends ListRecords
{
    protected static string $resource = MyOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [Action::make('catalogo')->label('Ver la colección')->url(config('app.frontend_url').'/obras')];
    }
}
