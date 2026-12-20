<?php

namespace App\Filament\Pages;

use App\Models\Artist;
use App\Notifications\PanelNotice;
use App\Support\Permisos;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * El artista autoriza, uno por uno, dónde puede usar ArtHub las imágenes de sus obras. Es un
 * registro de su decisión: no retira nada solo, pero avisa al equipo si quita un permiso.
 */
class UsosDeImagen extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $title = 'Uso de mis imágenes';

    protected static ?string $slug = 'uso-de-imagenes';

    protected static ?int $navigationSort = 5;

    private const HELP = [
        'web'        => 'Tus obras en arthub.com.pe.',
        'redes'      => 'Publicaciones en las cuentas de ArtHub.',
        'impresos'   => 'Catálogos, tarjetas y ferias.',
        'publicidad' => 'Anuncios pagados por ArtHub.',
        'prensa'     => 'Notas y entrevistas en medios.',
    ];

    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user?->artist !== null && $user->can(Permisos::PERFIL_ARTISTA);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403); // Filament lo comprueba después de mount()

        $uses = $this->artist()->image_uses ?? [];
        $this->form->fill(array_map(fn (string $use) => in_array($use, $uses, true), array_combine(array_keys(Artist::IMAGE_USES), array_keys(Artist::IMAGE_USES))));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Tu obra sigue siendo tuya. Tú eliges cada uso.')
                ->description(fn () => $this->artist()->image_uses_at
                    ? 'Última respuesta: '.$this->artist()->image_uses_at->copy()->timezone('America/Lima')->format('d/m/Y H:i').'. Lo que no enciendas no está autorizado.'
                    : 'Todavía no respondes. Lo que no enciendas no está autorizado.')
                ->schema(array_map(
                    fn (string $use) => Toggle::make($use)->label(Artist::IMAGE_USES[$use])->helperText(self::HELP[$use]),
                    array_keys(Artist::IMAGE_USES),
                )),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Guardar mi decisión')->submit('save')])]),
        ]);
    }

    public function save(): void
    {
        $artist = $this->artist();
        $before = $artist->image_uses ?? [];
        $state = $this->form->getState();
        $uses = array_values(array_filter(array_keys(Artist::IMAGE_USES), fn (string $use) => (bool) ($state[$use] ?? false)));
        $artist->update(['image_uses' => $uses, 'image_uses_at' => now()]);

        if ($removed = array_diff($before, $uses)) {
            $names = implode(', ', array_map(fn (string $use) => Artist::IMAGE_USES[$use], $removed));
            PanelNotice::toTeam(Permisos::ARTISTAS, "{$artist->name} retiró un permiso de imagen",
                "{$artist->name} ya no autoriza: {$names}. Retira sus imágenes de esos usos.", "/panel/artistas/{$artist->id}/edit");
        }

        Notification::make()->title('Guardamos tu decisión')->success()->send();
    }

    private function artist(): Artist
    {
        return auth()->user()->artist;
    }
}
