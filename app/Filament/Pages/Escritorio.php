<?php

namespace App\Filament\Pages;

use App\Filament\Resources\MyOrders\MyOrderResource;
use App\Filament\Resources\MyRequests\MyRequestResource;
use App\Support\Permisos;
use Filament\Pages\Dashboard;

/**
 * Escritorio del panel único. Cada widget decide si se muestra según los permisos
 * (revisión para el equipo, indicadores de sus obras para el artista). Quien no tiene
 * ningún indicador, como el comprador, va directo a «Mis pedidos» (o a «Mis solicitudes»).
 */
class Escritorio extends Dashboard
{
    public function mount(): void
    {
        $user = auth()->user();
        $hasIndicators = $user->can(Permisos::OBRAS_REVISAR) || $user->can(Permisos::OBRAS_PROPIAS);

        if ($hasIndicators || $user->can(Permisos::PEDIDOS)) {
            return;
        }
        if ($user->can(Permisos::PEDIDOS_PROPIOS)) {
            $this->redirect(MyOrderResource::getUrl());
        } elseif ($user->can(Permisos::SOLICITUDES_PROPIAS)) {
            $this->redirect(MyRequestResource::getUrl());
        }
    }
}
