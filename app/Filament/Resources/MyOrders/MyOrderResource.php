<?php

namespace App\Filament\Resources\MyOrders;

use App\Filament\Resources\MyOrders\Pages\ListMyOrders;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Support\Permisos;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Los pedidos del comprador: hechos con su cuenta o con su correo verificado. Solo lectura. */
class MyOrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?string $slug = 'mis-pedidos';

    protected static ?string $modelLabel = 'pedido';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Mis pedidos';

    protected static ?int $navigationSort = 4;

    /** Quien atiende todos los pedidos los ve en «Pedidos»; esta pantalla es del comprador. */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can(Permisos::PEDIDOS_PROPIOS) && ! $user->can(Permisos::PEDIDOS));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('artwork')->ownedBy(auth()->user());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')->label('Pedido')->description(fn (Order $r) => $r->created_at->format('d/m/Y')),
                TextColumn::make('artwork.title')->label('Obra')->description(fn (Order $r) => $r->presentationSummary()),
                TextColumn::make('total')->label('Total sin envío')->state(fn (Order $r) => $r->money($r->total)),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn (string $state) => Order::STATUS_LABELS[$state] ?? $state)
                    ->color(fn (string $state) => OrderResource::statusColor($state)),
            ])
            ->recordUrl(fn (Order $record) => $record->publicUrl())
            ->openRecordUrlInNewTab()
            ->emptyStateHeading('Todavía no tienes pedidos')
            ->emptyStateDescription('Cuando compres una obra desde su ficha, verás aquí en qué estado está.');
    }

    public static function getPages(): array
    {
        return ['index' => ListMyOrders::route('/')];
    }
}
