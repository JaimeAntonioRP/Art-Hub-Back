<?php

namespace App\Filament\Resources\Availability;

use App\Filament\Resources\Availability\Pages\ListAvailability;
use App\Models\Order;
use App\Support\Permisos;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * «Tenemos un comprador para tu obra. ¿Sigue disponible?» El artista ve la obra, el precio y
 * cómo la pidieron, nunca los datos del comprador.
 */
class AvailabilityResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHandRaised;

    protected static ?string $slug = 'confirmar-disponibilidad';

    protected static ?string $modelLabel = 'obra pedida';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Confirmar disponibilidad';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->usesArtistScreen(Permisos::VENTAS_PROPIAS, Permisos::PEDIDOS);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('artwork')->forArtist(auth()->user()?->artist);
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getEloquentQuery()->whereNull('artist_answer')->count() ?: null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description('Tenemos un comprador para estas obras. Confirma si todavía las tienes.')
            ->stackedOnMobile() // los artistas responden desde el celular
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('artwork.title')->label('Obra')->description(fn (Order $record) => $record->presentationSummary())->wrap(),
                TextColumn::make('created_at')->label('Pedida')->since(),
                TextColumn::make('base_price')->label('Precio de la obra')->state(fn (Order $record) => $record->money($record->base_price)),
                TextColumn::make('artist_answer')
                    ->label('Tu respuesta')
                    ->badge()
                    ->getStateUsing(fn (Order $record) => $record->artist_answer ?? 'pendiente')
                    ->formatStateUsing(fn (string $state) => Order::ANSWER_LABELS[$state] ?? 'Por responder')
                    ->color(fn (string $state) => [Order::ANSWER_YES => 'success', Order::ANSWER_NO => 'danger'][$state] ?? 'warning'),
            ])
            ->recordActions([
                Action::make('confirm')
                    ->label('Sí, coordinar recojo')
                    ->button()
                    ->color('success')
                    ->visible(fn (Order $record) => $record->artist_answer === null)
                    ->action(fn (Order $record) => $record->answerAvailability(Order::ANSWER_YES))
                    ->successNotificationTitle('Gracias. El equipo te escribirá para coordinar el recojo.'),
                Action::make('deny')
                    ->label('Ya no está disponible')
                    ->button()
                    ->color('gray')
                    ->visible(fn (Order $record) => $record->artist_answer !== Order::ANSWER_NO)
                    ->requiresConfirmation()
                    ->modalDescription('La obra dejará de ofrecerse en el catálogo y el equipo hablará con el comprador.')
                    ->action(fn (Order $record) => $record->answerAvailability(Order::ANSWER_NO))
                    ->successNotificationTitle('Le avisamos al equipo de ArtHub'),
            ])
            ->emptyStateHeading('Nada por confirmar')
            ->emptyStateDescription('Cuando alguien quiera comprar una de tus obras, te preguntaremos aquí si sigue disponible.');
    }

    public static function getPages(): array
    {
        return ['index' => ListAvailability::route('/')];
    }
}
