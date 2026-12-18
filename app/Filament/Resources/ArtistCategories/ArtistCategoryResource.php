<?php

namespace App\Filament\Resources\ArtistCategories;

use App\Filament\Resources\ArtistCategories\Pages\ManageArtistCategories;
use App\Models\ArtistCategory;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Categorías de artista (emergente, consagrado…): se muestran en las fichas y filtran el catálogo. */
class ArtistCategoryResource extends Resource
{
    protected static ?string $model = ArtistCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Configuración de venta';

    protected static ?string $slug = 'categorias-de-artistas';

    protected static ?string $modelLabel = 'categoría';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Categorías de artistas';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nombre')->placeholder('Consagrado')->required()->maxLength(80),
            TextInput::make('description')->label('Descripción')->helperText('Para el equipo; no se muestra en el sitio.')->maxLength(255),
            TextInput::make('sort')->label('Orden')->numeric()->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('name')->label('Categoría')->description(fn (ArtistCategory $r) => $r->description),
                TextColumn::make('artists_count')->label('Artistas')->counts('artists')->alignCenter(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->modalDescription('Los artistas de esta categoría quedan sin categoría.'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageArtistCategories::route('/')];
    }
}
