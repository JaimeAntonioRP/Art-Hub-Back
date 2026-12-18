<?php

namespace App\Filament\Resources\Artworks\Pages;

use App\Filament\Resources\Artworks\ArtworkResource;
use App\Models\Artwork;
use Filament\Resources\Pages\CreateRecord;

class CreateArtwork extends CreateRecord
{
    protected static string $resource = ArtworkResource::class;

    /** Quien gestiona solo sus obras registra siempre a su nombre y empieza en borrador. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (! ArtworkResource::editsAll()) {
            $data['artist_id'] = auth()->user()->artist->id;
            $data['status'] = Artwork::STATUS_BORRADOR;
        }

        return $data;
    }

    /** Tras crearla se sigue en la edición, donde se suben imágenes y documentos. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
