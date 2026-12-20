<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\MiPerfil;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Resources\Artworks\ArtworkResource;
use App\Filament\Resources\Availability\AvailabilityResource;
use App\Filament\Resources\MyImages\MyImageResource;
use App\Filament\Resources\MySales\MySaleResource;
use App\Models\Appointment;
use App\Models\Artist;
use App\Models\Artwork;
use App\Models\ArtworkImage;
use App\Models\Order;
use App\Support\Permisos;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Resumen del artista (§15): primero lo que espera su respuesta, luego sus obras por estado. */
class MyArtworksOverview extends StatsOverviewWidget
{
    /** Son conteos baratos: se muestran al abrir el escritorio, sin «Cargando…». */
    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        // No en el escritorio de quien gestiona todas las obras, salvo que también sea artista.
        return (bool) auth()->user()?->usesArtistScreen(Permisos::OBRAS_PROPIAS, Permisos::OBRAS_TODAS);
    }

    protected function getStats(): array
    {
        $user = auth()->user();
        $artist = $user->artist;
        $byStatus = $artist
            ? $artist->artworks()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')
            : collect();
        $observed = $byStatus[Artwork::STATUS_OBSERVADO] ?? 0;
        $images = ArtworkImage::query()->ofArtist($artist)->waitingArtist()->count();

        $stats = [
            Stat::make('Imágenes por aprobar', $images)
                ->description($images ? 'Esperan tu visto bueno' : 'Nada pendiente')
                ->color($images ? 'warning' : 'gray')
                ->url(MyImageResource::getUrl()),
        ];
        if (AvailabilityResource::canAccess()) {
            $asked = Order::query()->forArtist($artist)->whereNull('artist_answer')->count();
            $stats[] = Stat::make('Disponibilidad por confirmar', $asked)
                ->description($asked ? 'Hay un comprador esperando' : 'Nada pendiente')
                ->color($asked ? 'warning' : 'gray')
                ->url(AvailabilityResource::getUrl());
        }
        if (AppointmentResource::canAccess()) {
            $next = Appointment::query()->open()->where('artist_id', $artist?->id ?? 0)->where('starts_at', '>=', now())->orderBy('starts_at')->first();
            $stats[] = Stat::make('Próxima cita', $next ? $next->starts_at->copy()->timezone(Appointment::TIMEZONE)->format('d/m') : '—')
                ->description($next ? "{$next->when()} · ".Appointment::STATUS_LABELS[$next->status] : 'Agenda una para fotografiar tus obras')
                ->url(AppointmentResource::getUrl());
        }
        if (MySaleResource::canAccess()) {
            $stats[] = Stat::make('Ventas', MySaleResource::getEloquentQuery()->count())->url(MySaleResource::getUrl());
        }

        return [
            ...$stats,
            Stat::make('Obras registradas', $byStatus->sum())
                ->url(ArtworkResource::getUrl('index')),
            Stat::make('En revisión', $byStatus[Artwork::STATUS_EN_REVISION] ?? 0)
                ->description('El equipo de ArtHub las está revisando'),
            Stat::make('Con observaciones', $observed)
                ->description($observed ? 'Corrígelas y vuelve a enviarlas' : 'Nada pendiente')
                ->color($observed ? 'warning' : 'gray'),
            Stat::make('Publicadas', $byStatus[Artwork::STATUS_PUBLICADO] ?? 0)
                ->description('Perfil: '.Artist::STATUS_LABELS[$artist?->status ?? Artist::STATUS_PENDIENTE])
                ->color('success')
                ->url(MiPerfil::canAccess() ? MiPerfil::getUrl() : null),
        ];
    }

    protected function getColumns(): int
    {
        return 4;
    }
}
