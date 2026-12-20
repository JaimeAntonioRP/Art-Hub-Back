<?php

namespace App\Filament\Resources\Sales;

use App\Filament\Resources\Artworks\ArtworkResource;
use App\Filament\Resources\Sales\Pages\ListSales;
use App\Models\Sale;
use App\Support\PurchaseSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;

/**
 * Todas las reservas, ventas y transferencias registradas (§26). Solo consulta: los
 * registros se hacen desde la obra o desde la solicitud de origen.
 */
class SaleResource extends Resource
{
    protected static ?string $model = Sale::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $slug = 'ventas';

    protected static ?string $modelLabel = 'venta';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Ventas';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('date', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('artwork'))
            ->columns([
                TextColumn::make('date')->label('Fecha')->date('d/m/Y')->sortable(),
                TextColumn::make('type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => Sale::TYPE_LABELS[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        Sale::TYPE_VENTA => 'success',
                        Sale::TYPE_RESERVA => 'warning',
                        default => 'info',
                    }),
                TextColumn::make('artwork.title')
                    ->label('Obra')
                    ->description(fn (Sale $record) => $record->artwork?->code)
                    ->searchable(),
                TextColumn::make('party_name')
                    ->label('Comprador o propietario')
                    ->description(fn (Sale $record) => $record->party_email)
                    ->searchable(['party_name', 'party_email', 'party_document']),
                TextColumn::make('final_price')
                    ->label('Precio final')
                    ->formatStateUsing(fn ($state, Sale $record) => $state !== null ? Number::currency((float) $state, $record->currency ?? 'PEN', 'es_PE') : '—')
                    ->sortable(),
                TextColumn::make('artist_paid_at')
                    ->label('Pago al artista')
                    ->getStateUsing(fn (Sale $record) => match (true) {
                        $record->type !== Sale::TYPE_VENTA => '—',
                        $record->artist_paid_at !== null => 'Pagado el '.$record->artist_paid_at->format('d/m/Y'),
                        default => 'Pendiente',
                    })
                    ->description(fn (Sale $record) => $record->type === Sale::TYPE_VENTA
                        ? ($record->money($record->artistShare()) ?? 'Comisión por acordar')
                        : null),
                TextColumn::make('cancelled_at')
                    ->label('Estado')
                    ->badge()
                    ->getStateUsing(fn (Sale $record) => $record->isCancelled() ? 'Anulado' : 'Vigente')
                    ->color(fn (string $state) => $state === 'Anulado' ? 'danger' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('type')->label('Tipo')->options(Sale::TYPE_LABELS),
                TernaryFilter::make('cancelled_at')
                    ->label('Estado')
                    ->nullable()
                    ->placeholder('Todos')
                    ->trueLabel('Anulados')
                    ->falseLabel('Vigentes')
                    ->default(false),
            ])
            ->recordActions([
                Action::make('payArtist')
                    ->label('Registrar pago al artista')
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->visible(fn (Sale $record) => $record->type === Sale::TYPE_VENTA && ! $record->isCancelled() && ! $record->artist_paid_at)
                    ->modalDescription('Deja constancia de un pago que ya hiciste. El artista lo ve en «Mis ventas».')
                    ->fillForm(fn (Sale $record) => [
                        'commission_percent' => $record->commission_percent ?? PurchaseSettings::get('compras_comision'),
                        'artist_paid_at' => now()->toDateString(),
                    ])
                    ->schema([
                        TextInput::make('commission_percent')->label('Comisión de ArtHub')->suffix('%')->numeric()->minValue(0)->maxValue(100)->required(),
                        DatePicker::make('artist_paid_at')->label('Fecha del pago')->maxDate(now())->required(),
                    ])
                    ->action(fn (Sale $record, array $data) => $record->update($data))
                    ->successNotificationTitle('Pago registrado'),
            ])
            ->recordUrl(fn (Sale $record) => ArtworkResource::getUrl('edit', ['record' => $record->artwork_id]))
            ->emptyStateHeading('Todavía no hay ventas registradas')
            ->emptyStateDescription('Se registran desde la ficha de la obra (pestaña Ventas) o desde una solicitud.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSales::route('/'),
        ];
    }
}
