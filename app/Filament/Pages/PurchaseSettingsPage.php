<?php

namespace App\Filament\Pages;

use App\Support\Paises;
use App\Support\Permisos;
use App\Support\PurchaseSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** A qué países se envía, los avisos de envío y las instrucciones de pago de los pedidos. */
class PurchaseSettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'Configuración de venta';

    protected static ?string $title = 'Envíos y pagos';

    protected static ?string $slug = 'envios-y-pagos';

    protected static ?int $navigationSort = 2;

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(Permisos::COMPRAS_CONFIG);
    }

    public function mount(): void
    {
        $this->form->fill(PurchaseSettings::all());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Compra en el sitio')
                    ->schema([
                        Toggle::make('compras_activas')
                            ->label('Mostrar «Comprar» en las fichas')
                            ->helperText('Solo en obras disponibles y con precio a la vista. Si lo apagas, queda solo el formulario de solicitud.'),
                    ]),
                Section::make('Países de envío')
                    ->description('Perú admite todas las presentaciones; fuera del Perú, solo las marcadas «Se envía fuera del Perú».')
                    ->schema([
                        CheckboxList::make('compras_paises')
                            ->hiddenLabel()
                            ->options(Paises::TODOS)
                            ->columns(4)
                            ->bulkToggleable()
                            ->required(),
                    ]),
                Section::make('Comisión de ArtHub')
                    ->description('Se propone al registrar cada venta, donde se puede cambiar. Con ella el artista ve cuánto le corresponde.')
                    ->schema([
                        TextInput::make('compras_comision')
                            ->label('Porcentaje por venta')
                            ->suffix('%')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100)
                            ->helperText('Déjalo vacío mientras no esté acordado: el artista verá «Por acordar».'),
                    ]),
                Section::make('Textos para el comprador')
                    ->schema([
                        Textarea::make('compras_aviso_peru')->label('Aviso para envíos dentro del Perú')->rows(2),
                        Textarea::make('compras_aviso_internacional')->label('Aviso para envíos al extranjero')->rows(2),
                        Textarea::make('compras_envio')->label('Sobre el costo de envío')->rows(2),
                        Textarea::make('compras_instrucciones_pago')
                            ->label('Cómo se paga')
                            ->helperText('Va en el correo de confirmación y en la página del pedido. Cada línea es un párrafo.')
                            ->rows(4)
                            ->required(),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Guardar cambios')->submit('save')])]),
        ]);
    }

    public function save(): void
    {
        PurchaseSettings::save($this->form->getState());

        Notification::make()->title('Ajustes guardados')->success()->send();
    }
}
