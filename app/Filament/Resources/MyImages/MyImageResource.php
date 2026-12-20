<?php

namespace App\Filament\Resources\MyImages;

use App\Filament\Resources\MyImages\Pages\ListMyImages;
use App\Models\ArtworkImage;
use App\Support\Disks;
use App\Support\Permisos;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * El artista da su visto bueno a las imágenes que el equipo cargó de sus obras, o pide una
 * corrección. Las que sube él mismo ya cuentan como aprobadas.
 */
class MyImageResource extends Resource
{
    protected static ?string $model = ArtworkImage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckCircle;

    protected static ?string $slug = 'aprobar-imagenes';

    protected static ?string $modelLabel = 'imagen';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Aprobar imágenes';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->usesArtistScreen(Permisos::OBRAS_PROPIAS, Permisos::OBRAS_TODAS);
    }

    public static function canCreate(): bool
    {
        return false; // las imágenes se suben desde la ficha de cada obra
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('artwork')->ofArtist(auth()->user()?->artist);
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getEloquentQuery()->waitingArtist()->count() ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description('Así se ven tus obras en ArtHub. Apruébalas o, si una imagen no es fiel a tu cuadro, pide la corrección.')
            ->defaultSort('id', 'desc')
            ->contentGrid(['md' => 2, 'xl' => 3])
            ->columns([
                Stack::make([
                    ImageColumn::make('preview')
                        ->getStateUsing(fn (ArtworkImage $record) => Disks::absoluteUrl($record->url))
                        ->imageHeight(280)
                        ->extraImgAttributes(['style' => 'object-fit: contain; width: auto; max-width: 100%', 'loading' => 'lazy'])
                        ->url(fn (ArtworkImage $record) => Disks::absoluteUrl($record->url))
                        ->openUrlInNewTab(),
                    TextColumn::make('artwork.title')->weight(FontWeight::SemiBold)->searchable(),
                    TextColumn::make('artist_approval')
                        ->badge()
                        ->getStateUsing(fn (ArtworkImage $record) => $record->artist_approval ?? 'pendiente')
                        ->formatStateUsing(fn (string $state) => [ArtworkImage::APPROVED => 'Aprobada', ArtworkImage::NEEDS_FIX => 'Pediste corrección'][$state] ?? 'Por aprobar')
                        ->color(fn (string $state) => [ArtworkImage::APPROVED => 'success', ArtworkImage::NEEDS_FIX => 'info'][$state] ?? 'warning'),
                    TextColumn::make('artist_note')->color('gray')->wrap(),
                ])->space(3),
            ])
            ->filters([
                SelectFilter::make('answer')
                    ->label('Mostrar')
                    ->options(['pendiente' => 'Por aprobar', ArtworkImage::APPROVED => 'Aprobadas', ArtworkImage::NEEDS_FIX => 'Con corrección pedida'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'pendiente' => $query->whereNull('artist_approval'),
                        default => $query->where('artist_approval', $data['value']),
                    }),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Aprobar')
                    ->button()
                    ->color('success')
                    ->visible(fn (ArtworkImage $record) => $record->artist_approval !== ArtworkImage::APPROVED)
                    ->action(fn (ArtworkImage $record) => $record->approve())
                    ->successNotificationTitle('Imagen aprobada'),
                Action::make('requestFix')
                    ->label('Pedir corrección')
                    ->button()
                    ->color('gray')
                    ->visible(fn (ArtworkImage $record) => $record->artist_approval !== ArtworkImage::NEEDS_FIX)
                    ->schema([
                        Textarea::make('note')
                            ->label('Qué hay que corregir')
                            ->placeholder('Los colores se ven más oscuros que en el cuadro.')
                            ->required()
                            ->maxLength(1000)
                            ->rows(3),
                    ])
                    ->action(fn (ArtworkImage $record, array $data) => $record->requestFix($data['note']))
                    ->successNotificationTitle('Le avisamos al equipo de ArtHub'),
            ])
            ->emptyStateHeading('No hay imágenes')
            ->emptyStateDescription('Cuando el equipo fotografíe tus obras, las verás aquí antes de publicarlas.');
    }

    public static function getPages(): array
    {
        return ['index' => ListMyImages::route('/')];
    }
}
