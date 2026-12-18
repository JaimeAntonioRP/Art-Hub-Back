<?php

namespace App\Filament\Resources\ArtistCategories\Pages;

use App\Filament\Resources\ArtistCategories\ArtistCategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageArtistCategories extends ManageRecords
{
    protected static string $resource = ArtistCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nueva categoría')];
    }
}
