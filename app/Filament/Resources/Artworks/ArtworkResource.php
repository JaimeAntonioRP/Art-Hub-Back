<?php

namespace App\Filament\Resources\Artworks;

use App\Filament\RelationManagers\ArtworkCertificatesRelationManager;
use App\Filament\RelationManagers\ArtworkDocumentsRelationManager;
use App\Filament\RelationManagers\ArtworkHistoryRelationManager;
use App\Filament\RelationManagers\ArtworkImagesRelationManager;
use App\Filament\RelationManagers\ArtworkOwnershipsRelationManager;
use App\Filament\RelationManagers\ArtworkSalesRelationManager;
use App\Filament\RelationManagers\ReviewNotesRelationManager;
use App\Filament\Resources\Artworks\Pages\CreateArtwork;
use App\Filament\Resources\Artworks\Pages\EditArtwork;
use App\Filament\Resources\Artworks\Pages\ListArtworks;
use App\Filament\Resources\Artworks\Pages\ViewArtwork;
use App\Filament\Schemas\ArtworkFields;
use App\Filament\Tables\ArtworksTable;
use App\Models\Artwork;
use App\Support\Permisos;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Obras en el panel único (§7, §10, §15). Lo que cada uno ve depende de sus permisos:
 * - «obras.todas»: todas las obras y todos los campos (artista, muestra, modelo 3D);
 * - «obras.revisar»: todas las obras, con las acciones del flujo de revisión;
 * - «obras.propias»: solo las de su perfil de artista («Mis obras»).
 * La ArtworkPolicy decide qué se puede ver, editar o borrar de cada una.
 */
class ArtworkResource extends Resource
{
    protected static ?string $model = Artwork::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $slug = 'obras';

    protected static ?string $modelLabel = 'obra';

    /** En español solo va mayúscula inicial: «Crear obra», no «Crear Obra». */
    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?int $navigationSort = 0;

    /** ¿Edita todos los campos de cualquier obra (lo que antes era el panel de administración)? */
    public static function editsAll(): bool
    {
        return (bool) auth()->user()?->can(Permisos::OBRAS_TODAS);
    }

    /** ¿Ve las obras de todos los artistas? */
    public static function seesAll(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can(Permisos::OBRAS_TODAS) || $user?->can(Permisos::OBRAS_REVISAR));
    }

    public static function getPluralModelLabel(): string
    {
        return static::seesAll() ? 'Obras' : 'Mis obras';
    }

    public static function getNavigationLabel(): string
    {
        return static::getPluralModelLabel();
    }

    /** Además de la policy, quien solo gestiona las suyas solo recibe las de su perfil. */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        return static::seesAll() ? $query : $query->where('artist_id', auth()->user()?->artist?->id ?? 0);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components(ArtworkFields::sections(forAdmin: static::editsAll()));
    }

    public static function table(Table $table): Table
    {
        return ArtworksTable::configure($table, seesAll: static::seesAll());
    }

    public static function getRelations(): array
    {
        return [
            ArtworkImagesRelationManager::class,
            ArtworkDocumentsRelationManager::class,
            ReviewNotesRelationManager::class,
            ArtworkCertificatesRelationManager::class,
            ArtworkSalesRelationManager::class,
            ArtworkOwnershipsRelationManager::class,
            ArtworkHistoryRelationManager::class,
        ];
    }

    /** Obras esperando revisión, en el menú lateral de quien revisa. */
    public static function getNavigationBadge(): ?string
    {
        if (! auth()->user()?->can(Permisos::OBRAS_REVISAR)) {
            return null;
        }

        $pending = Artwork::where('status', Artwork::STATUS_EN_REVISION)->count();

        return $pending ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'info';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListArtworks::route('/'),
            'create' => CreateArtwork::route('/create'),
            'edit' => EditArtwork::route('/{record}/edit'),
            'view' => ViewArtwork::route('/{record}'),
        ];
    }
}
