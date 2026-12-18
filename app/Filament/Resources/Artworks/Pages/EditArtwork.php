<?php

namespace App\Filament\Resources\Artworks\Pages;

use App\Filament\Actions\ArtworkReviewActions;
use App\Filament\Resources\Artworks\ArtworkResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditArtwork extends EditRecord
{
    protected static string $resource = ArtworkResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...ArtworkReviewActions::forRecord(),
            ActionGroup::make([DeleteAction::make()]),
        ];
    }

    /** Quien gestiona solo sus obras no cambia de dueño ni de estado desde el formulario. */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (! ArtworkResource::editsAll()) {
            unset($data['artist_id'], $data['status']);
        }

        return $data;
    }

    /**
     * Tras una acción de revisión, la insignia de estado debe reflejarla. Si ya no puede
     * editarla (por ejemplo, el artista la envió a revisión), pasa a la vista de solo lectura.
     */
    protected function afterActionCalled(Action $action): void
    {
        parent::afterActionCalled($action);

        if (! auth()->user()->can('update', $this->getRecord()->refresh())) {
            $this->redirect(ArtworkResource::getUrl('view', ['record' => $this->getRecord()]));

            return;
        }

        $this->refreshFormData(['status']);
    }
}
