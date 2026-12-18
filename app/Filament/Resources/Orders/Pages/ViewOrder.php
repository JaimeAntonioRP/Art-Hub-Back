<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use InvalidArgumentException;

/** Un pedido y sus acciones: confirmar el pago, marcar envío y entrega, cancelar. */
class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    public function getTitle(): string
    {
        return "Pedido {$this->getRecord()->code}";
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->transition('confirmPayment', Order::STATUS_PAGADO, 'Confirmar pago', 'success', Heroicon::OutlinedBanknotes,
                'Al comprador le llega un correo y la obra queda reservada en el catálogo.'),
            $this->transition('markShipped', Order::STATUS_ENVIADO, 'Marcar como enviado', 'info', Heroicon::OutlinedTruck,
                'Al comprador le llega un correo. Puedes agregar el número de seguimiento en la nota.'),
            $this->transition('markDelivered', Order::STATUS_ENTREGADO, 'Marcar como entregado', 'success', Heroicon::OutlinedCheckBadge,
                'Recuerda registrar la venta en la ficha de la obra para emitir el certificado y cambiar el propietario.'),
            $this->transition('cancel', Order::STATUS_CANCELADO, 'Cancelar pedido', 'danger', Heroicon::OutlinedXCircle,
                'Al comprador le llega un correo. Si el pago estaba confirmado, la obra vuelve a estar disponible.'),
            Action::make('notes')
                ->label('Notas internas')
                ->color('gray')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->fillForm(fn () => ['admin_notes' => $this->getRecord()->admin_notes])
                ->schema([Textarea::make('admin_notes')->label('Notas internas')->helperText('Solo las ve el equipo.')->rows(4)])
                ->action(function (array $data) {
                    $this->getRecord()->update(['admin_notes' => $data['admin_notes']]);
                    Notification::make()->title('Notas guardadas')->success()->send();
                }),
        ];
    }

    private function transition(string $name, string $status, string $label, string $color, Heroicon $icon, string $help): Action
    {
        return Action::make($name)
            ->label($label)
            ->color($color)
            ->icon($icon)
            ->visible(fn () => auth()->user()->can('update', $this->getRecord()) && $this->getRecord()->canTransitionTo($status))
            ->modalHeading("{$label} · {$this->getRecord()->code}")
            ->modalDescription($help)
            ->modalSubmitActionLabel($label)
            ->schema([Textarea::make('note')->label('Nota para el comprador (opcional)')->helperText('Va en el correo.')->rows(3)])
            ->action(function (array $data, Action $action) use ($status) {
                try {
                    $this->getRecord()->transitionTo($status, $data['note'] ?? null);
                } catch (InvalidArgumentException $e) {
                    Notification::make()->title('No se pudo completar')->body($e->getMessage())->danger()->send();
                    $action->halt();
                }
                Notification::make()->title('Pedido actualizado')->body('Le enviamos el aviso al comprador.')->success()->send();
                $this->refreshFormData(['status']);
            });
    }
}
