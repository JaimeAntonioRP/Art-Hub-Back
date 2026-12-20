<?php

namespace App\Filament\Resources\Appointments\Pages;

use App\Filament\Resources\Appointments\AppointmentResource;
use App\Models\Appointment;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAppointments extends ManageRecords
{
    protected static string $resource = AppointmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Agendar cita')
                ->modalHeading('Agendar cita')
                ->createAnother(false)
                // El artista pide la suya y queda por confirmar; la que crea el equipo ya está confirmada.
                ->mutateDataUsing(fn (array $data) => AppointmentResource::managesAll()
                    ? [...$data, 'status' => Appointment::STATUS_CONFIRMADA]
                    : [...$data, 'artist_id' => auth()->user()->artist->id, 'status' => Appointment::STATUS_SOLICITADA])
                ->after(fn (Appointment $record) => AppointmentResource::notifyOther($record, 'Nueva cita de digitalización')),
        ];
    }
}
