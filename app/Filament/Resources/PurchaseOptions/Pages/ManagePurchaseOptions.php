<?php

namespace App\Filament\Resources\PurchaseOptions\Pages;

use App\Filament\Resources\PurchaseOptions\PurchaseOptionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Enums\Width;

class ManagePurchaseOptions extends ManageRecords
{
    protected static string $resource = PurchaseOptionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nueva opción')->modalWidth(Width::FourExtraLarge)];
    }
}
