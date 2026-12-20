<?php

namespace App\Filament\Resources\ArtistCategories;

use App\Filament\Resources\ArtistCategories\Pages\ManageArtistCategories;
use App\Models\ArtistCategory;
use App\Support\Disks;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Colecciones de autor: agrupan a los artistas por trayectoria en la portada, /colecciones y el catálogo. */
class ArtistCategoryResource extends Resource
{
    protected static ?string $model = ArtistCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Configuración de venta';

    protected static ?string $slug = 'categorias-de-artistas';

    protected static ?string $modelLabel = 'colección';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Colecciones de autor';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nombre')->placeholder('Grandes maestros')->required()->maxLength(80),
            Textarea::make('description')->label('Descripción')->helperText('Se muestra en el sitio.')->rows(3)->maxLength(255),
            TextInput::make('price_label')->label('Precio referencial')->placeholder('De 500 a 3,000 USD')->maxLength(120),
            Select::make('status')->label('Estado')->options(ArtistCategory::STATUS_LABELS)
                ->default(ArtistCategory::STATUS_PROXIMAMENTE)->required(),
            Select::make('theme')->label('Estilo de sala')->options(ArtistCategory::THEMES)->default('claro')->required(),
            FileUpload::make('image')->label('Imagen')->helperText('Vertical, de al menos 800 px de ancho. Usa solo obras con permiso del artista.')
                ->image()->disk(Disks::mediaName())->directory('colecciones')->visibility('public')->maxSize(8192),
            TextInput::make('sort')->label('Orden')->numeric()->default(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('name')->label('Colección')->description(fn (ArtistCategory $r) => $r->description),
                TextColumn::make('price_label')->label('Precio referencial')->placeholder('—'),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn (string $state) => ArtistCategory::STATUS_LABELS[$state] ?? $state)
                    ->color(fn (string $state) => $state === ArtistCategory::STATUS_DISPONIBLE ? 'success' : 'gray'),
                TextColumn::make('artists_count')->label('Artistas')->counts('artists')->alignCenter(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->modalDescription('Los artistas de esta colección quedan sin colección.'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageArtistCategories::route('/')];
    }
}
