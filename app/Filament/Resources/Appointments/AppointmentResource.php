<?php

namespace App\Filament\Resources\Appointments;

use App\Filament\Resources\Appointments\Pages\ManageAppointments;
use App\Models\Appointment;
use App\Models\Artist;
use App\Notifications\PanelNotice;
use App\Support\Permisos;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Citas para fotografiar las obras. Con «citas.gestionar» se ven y confirman todas; con
 * «citas.propias», el artista pide y mueve solo las suyas.
 */
class AppointmentResource extends Resource
{
    protected static ?string $model = Appointment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $slug = 'citas';

    protected static ?string $modelLabel = 'cita';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Citas';

    protected static ?int $navigationSort = 2;

    /** ¿Gestiona las citas de todos los artistas? */
    public static function managesAll(): bool
    {
        return (bool) auth()->user()?->can(Permisos::CITAS);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with('artist');

        return static::managesAll() ? $query : $query->where('artist_id', auth()->user()?->artist?->id ?? 0);
    }

    /** Al equipo, las que esperan confirmación. */
    public static function getNavigationBadge(): ?string
    {
        return static::managesAll()
            ? ((string) Appointment::where('status', Appointment::STATUS_SOLICITADA)->count() ?: null)
            : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Select::make('artist_id')
                ->label('Artista')
                ->options(fn () => Artist::approved()->orderBy('name')->pluck('name', 'id'))
                ->searchable()
                ->required()
                ->visible(fn () => static::managesAll()),
            DateTimePicker::make('starts_at')
                ->label('Día y hora')
                ->helperText('Hora de Perú.')
                ->timezone(Appointment::TIMEZONE)
                ->seconds(false)
                ->minutesStep(15)
                ->minDate(fn (string $operation) => $operation === 'create' ? now() : null)
                ->required(),
            TextInput::make('place')->label('Lugar')->default('Taller del artista')->required()->maxLength(160),
            Textarea::make('note')
                ->label('Qué obras se van a fotografiar')
                ->placeholder('3 óleos medianos y uno grande')
                ->rows(3)
                ->maxLength(1000),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description(fn () => static::managesAll() ? null : 'Pide una cita para fotografiar tus obras. El equipo te la confirma.')
            ->stackedOnMobile()
            ->defaultSort('starts_at', 'desc')
            ->columns([
                TextColumn::make('starts_at')->label('Día y hora')->state(fn (Appointment $record) => $record->when())->sortable(),
                TextColumn::make('artist.name')->label('Artista')->searchable()->visible(fn () => static::managesAll()),
                TextColumn::make('place')->label('Lugar')->description(fn (Appointment $record) => $record->note)->wrap(),
                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => Appointment::STATUS_LABELS[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        Appointment::STATUS_SOLICITADA => 'warning',
                        Appointment::STATUS_CONFIRMADA => 'info',
                        Appointment::STATUS_REALIZADA => 'success',
                        default => 'gray',
                    }),
            ])
            ->filters([SelectFilter::make('status')->label('Estado')->options(Appointment::STATUS_LABELS)])
            ->recordActions([
                self::move('confirm', Appointment::STATUS_CONFIRMADA, 'Confirmar', 'success', 'Cita confirmada')
                    ->visible(fn (Appointment $record) => static::managesAll() && $record->status === Appointment::STATUS_SOLICITADA),
                self::move('done', Appointment::STATUS_REALIZADA, 'Marcar como realizada', 'gray', 'Cita realizada')
                    ->visible(fn (Appointment $record) => static::managesAll() && $record->status === Appointment::STATUS_CONFIRMADA),
                EditAction::make()
                    ->label('Cambiar fecha')
                    ->modalHeading('Cambiar la cita')
                    // Si la mueve el artista, vuelve a necesitar la confirmación del equipo.
                    ->mutateDataUsing(fn (array $data) => static::managesAll() ? $data : [...$data, 'status' => Appointment::STATUS_SOLICITADA])
                    ->after(fn (Appointment $record) => self::notifyOther($record, 'Cambió una cita')),
                self::move('cancel', Appointment::STATUS_CANCELADA, 'Cancelar', 'danger', 'Cita cancelada')
                    ->visible(fn (Appointment $record) => auth()->user()->can('update', $record)),
            ])
            ->emptyStateHeading('No hay citas')
            ->emptyStateDescription(fn () => static::managesAll() ? 'Las citas que pidan los artistas aparecerán aquí.' : 'Agenda la primera para que fotografiemos tus obras.');
    }

    private static function move(string $name, string $status, string $label, string $color, string $done): Action
    {
        return Action::make($name)
            ->label($label)
            ->color($color)
            ->requiresConfirmation()
            ->modalDescription(fn (Appointment $record) => "{$record->when()} · {$record->place}")
            ->action(function (Appointment $record) use ($status, $done) {
                abort_unless(auth()->user()->can('update', $record), 403);
                $record->update(['status' => $status]);
                self::notifyOther($record, $done);
            })
            ->successNotificationTitle($done);
    }

    /** Avisa a la otra parte: al artista si la movió el equipo, y al equipo si la movió el artista. */
    public static function notifyOther(Appointment $appointment, string $subject): void
    {
        $text = "Cita del {$appointment->when()} en {$appointment->place}. Estado: ".Appointment::STATUS_LABELS[$appointment->status].'.';

        static::managesAll()
            ? PanelNotice::toArtist($appointment->artist?->user, $subject, $text, '/panel/citas')
            : PanelNotice::toTeam(Permisos::CITAS, "{$subject}: {$appointment->artist?->name}", $text, '/panel/citas');
    }

    public static function getPages(): array
    {
        return ['index' => ManageAppointments::route('/')];
    }
}
