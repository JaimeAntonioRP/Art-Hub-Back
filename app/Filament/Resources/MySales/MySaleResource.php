<?php

namespace App\Filament\Resources\MySales;

use App\Filament\Resources\MySales\Pages\ListMySales;
use App\Models\Sale;
use App\Support\Permisos;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Ventas de las obras del artista: precio, comisión, lo que le corresponde y si ya se le pagó. */
class MySaleResource extends Resource
{
    protected static ?string $model = Sale::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $slug = 'mis-ventas';

    protected static ?string $modelLabel = 'venta';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Mis ventas';

    protected static ?int $navigationSort = 3;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->usesArtistScreen(Permisos::VENTAS_PROPIAS, Permisos::VENTAS);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** Solo ventas vigentes de sus obras, y sin cargar los datos del comprador. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->select(['id', 'artwork_id', 'type', 'date', 'final_price', 'currency', 'commission_percent', 'artist_paid_at', 'cancelled_at'])
            ->with('artwork')
            ->where('type', Sale::TYPE_VENTA)
            ->whereNull('cancelled_at')
            ->whereHas('artwork', fn (Builder $q) => $q->where('artist_id', auth()->user()?->artist?->id ?? 0));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description('El marco y el envío los paga el comprador aparte.')
            ->stackedOnMobile()
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('artwork.title')->label('Obra')->description(fn (Sale $record) => $record->artwork?->code)->wrap(),
                TextColumn::make('date')->label('Fecha')->date('d/m/Y'),
                TextColumn::make('final_price')->label('Precio')->state(fn (Sale $record) => $record->money($record->final_price) ?? '—'),
                TextColumn::make('commission_percent')
                    ->label('Comisión de ArtHub')
                    ->state(fn (Sale $record) => $record->commission_percent === null ? 'Por acordar' : (float) $record->commission_percent.' %'),
                TextColumn::make('share')
                    ->label('Te corresponde')
                    ->weight(FontWeight::SemiBold)
                    ->state(fn (Sale $record) => $record->money($record->artistShare()) ?? 'Por acordar'),
                TextColumn::make('artist_paid_at')
                    ->label('Pago')
                    ->badge()
                    ->state(fn (Sale $record) => $record->artist_paid_at ? 'Pagado el '.$record->artist_paid_at->format('d/m/Y') : 'Pendiente')
                    ->color(fn (string $state) => $state === 'Pendiente' ? 'warning' : 'success'),
            ])
            ->emptyStateHeading('Todavía no tienes ventas')
            ->emptyStateDescription('Cuando se venda una obra tuya, verás aquí el precio, la comisión y tu pago.');
    }

    public static function getPages(): array
    {
        return ['index' => ListMySales::route('/')];
    }
}
