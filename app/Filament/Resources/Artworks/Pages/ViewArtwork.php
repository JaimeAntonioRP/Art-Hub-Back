<?php

namespace App\Filament\Resources\Artworks\Pages;

use App\Filament\Actions\ArtworkReviewActions;
use App\Filament\Resources\Artworks\ArtworkResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/** Ficha de solo lectura: para el artista mientras se revisa su obra, y para quien solo revisa. */
class ViewArtwork extends ViewRecord
{
    protected static string $resource = ArtworkResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...ArtworkReviewActions::forRecord(),
            EditAction::make(),
        ];
    }

    protected function afterActionCalled(\Filament\Actions\Action $action): void
    {
        parent::afterActionCalled($action);

        $this->refreshFormData(['status']);
    }
}
