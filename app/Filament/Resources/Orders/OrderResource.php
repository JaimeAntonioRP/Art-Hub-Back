<?php

namespace App\Filament\Resources\Orders;

use App\Filament\Resources\Artworks\ArtworkResource;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Order;
use App\Support\Paises;
use App\Support\Permisos;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Pedidos de compra hechos desde el sitio: el equipo confirma el pago y el envío. */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?string $recordTitleAttribute = 'code';

    protected static ?string $slug = 'pedidos';

    protected static ?string $modelLabel = 'pedido';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Pedidos';

    protected static ?int $navigationSort = 1;

    /** El listado de todos; quien solo ve los suyos usa «Mis pedidos». */
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(Permisos::PEDIDOS);
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            Order::STATUS_PENDIENTE => 'warning',
            Order::STATUS_PAGADO, Order::STATUS_ENVIADO => 'info',
            Order::STATUS_ENTREGADO => 'success',
            default => 'gray',
        };
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Pedido')->columnSpan(2)->columns(2)->schema([
                TextEntry::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn (string $state) => Order::STATUS_LABELS[$state] ?? $state)
                    ->color(fn (string $state) => self::statusColor($state)),
                TextEntry::make('created_at')->label('Hecho el')->dateTime('d/m/Y H:i'),
                TextEntry::make('artwork.title')->label('Obra')
                    ->url(fn (Order $record) => ArtworkResource::getUrl('edit', ['record' => $record->artwork_id]))
                    ->belowContent(fn (Order $record) => $record->artwork?->artist_name.' · '.$record->artwork?->code),
                TextEntry::make('base_price')->label('Precio de la obra')->state(fn (Order $r) => $r->money($r->base_price)),
                TextEntry::make('presentation')->label('Presentación')
                    ->state(fn (Order $r) => $r->presentation['name'])
                    ->suffix(fn (Order $r) => (float) $r->presentation['price'] > 0 ? ' (+ '.$r->money($r->presentation['price']).')' : ' (incluido)'),
                TextEntry::make('extras_summary')->label('Extras')->placeholder('Sin extras')->listWithLineBreaks()
                    ->state(fn (Order $record) => collect($record->extras ?? [])->map(fn (array $e) => "{$e['group']}: {$e['choice']}"
                        .((float) $e['price'] > 0 ? ' (+ '.$record->money($e['price']).')' : ''))->all()),
                TextEntry::make('total')->label('Total sin envío')->state(fn (Order $r) => $r->money($r->total))->weight('bold')->size('lg'),
                TextEntry::make('artist_answer')->label('¿Sigue disponible? (artista)')->badge()
                    ->getStateUsing(fn (Order $r) => $r->artist_answer ?? 'pendiente')
                    ->formatStateUsing(fn (string $state) => Order::ANSWER_LABELS[$state] ?? 'Sin respuesta')
                    ->color(fn (string $state) => [Order::ANSWER_YES => 'success', Order::ANSWER_NO => 'danger'][$state] ?? 'gray'),
                TextEntry::make('message')->label('Mensaje del comprador')->placeholder('Sin mensaje')->columnSpanFull(),
            ]),
            Section::make('Comprador')->columnSpan(1)->schema([
                TextEntry::make('buyer_name')->label('Nombre'),
                TextEntry::make('buyer_email')->label('Correo')->copyable(),
                TextEntry::make('buyer_phone')->label('Teléfono o WhatsApp')->placeholder('—')->copyable(),
                TextEntry::make('country')->label('Envío a')
                    ->formatStateUsing(fn (string $state, Order $record) => trim(($record->city ? "{$record->city}, " : '').Paises::name($state))),
                TextEntry::make('user.email')->label('Cuenta')->placeholder('Compró sin cuenta'),
                TextEntry::make('admin_notes')->label('Notas internas')->placeholder('Sin notas'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('artwork'))
            ->columns([
                TextColumn::make('code')->label('Pedido')->searchable()->description(fn (Order $r) => $r->created_at->format('d/m/Y H:i')),
                TextColumn::make('artwork.title')->label('Obra')->description(fn (Order $r) => $r->presentationSummary()),
                TextColumn::make('buyer_name')->label('Comprador')->description(fn (Order $r) => $r->buyer_email)->searchable(['buyer_name', 'buyer_email']),
                TextColumn::make('country')->label('Envío a')->formatStateUsing(fn (string $state) => Paises::name($state)),
                TextColumn::make('total')->label('Total')->state(fn (Order $r) => $r->money($r->total))->alignEnd(),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn (string $state) => Order::STATUS_LABELS[$state] ?? $state)
                    ->color(fn (string $state) => self::statusColor($state)),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado')->options(Order::STATUS_LABELS),
            ])
            ->recordActions([ViewAction::make()])
            ->emptyStateHeading('Todavía no hay pedidos')
            ->emptyStateDescription('Cuando alguien compre una obra desde su ficha, el pedido aparecerá aquí.');
    }

    /** Pedidos esperando el pago, en el menú lateral. */
    public static function getNavigationBadge(): ?string
    {
        $pending = Order::where('status', Order::STATUS_PENDIENTE)->count();

        return $pending ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
        ];
    }
}
