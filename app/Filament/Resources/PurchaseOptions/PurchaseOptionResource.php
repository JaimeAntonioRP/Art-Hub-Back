<?php

namespace App\Filament\Resources\PurchaseOptions;

use App\Filament\Resources\PurchaseOptions\Pages\ManagePurchaseOptions;
use App\Models\PurchaseOption;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Opciones de compra que elige el comprador en la ficha: cómo recibe la obra (enrollada,
 * con bastidor, enmarcada…), cuánto cuesta cada una y sus extras (madera, acabado…).
 */
class PurchaseOptionResource extends Resource
{
    protected static ?string $model = PurchaseOption::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Configuración de venta';

    protected static ?string $slug = 'opciones-de-compra';

    protected static ?string $modelLabel = 'opción de compra';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Opciones de compra';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        $prices = fn () => [
            TextInput::make('price_pen')->label('Adicional en soles')->prefix('S/')->numeric()->minValue(0)->default(0)->required(),
            TextInput::make('price_usd')->label('Adicional en dólares')->prefix('USD')->numeric()->minValue(0)->default(0)->required(),
        ];

        return $schema->columns(1)->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->label('Nombre')->placeholder('Enmarcada')->required()->maxLength(80),
                TextInput::make('description')->label('Descripción corta')->placeholder('Con marco de madera hecho a medida.')->maxLength(255),
                ...$prices(),
                Toggle::make('ships_international')
                    ->label('Se envía fuera del Perú')
                    ->helperText('Si está apagado, solo se ofrece para envíos dentro del Perú.'),
                Toggle::make('is_default')->label('Viene elegida por defecto'),
                TagsInput::make('supports')
                    ->label('Solo para estos soportes')
                    ->placeholder('papel')
                    ->helperText('Vacío: para todas las obras. Con «papel», solo para obras cuyo soporte diga papel.'),
                Toggle::make('is_active')->label('Activa')->default(true),
            ]),
            Repeater::make('extras')
                ->label('Extras que elige el comprador')
                ->helperText('Por ejemplo, para «Enmarcada»: Madera, Acabado y Protección. La primera opción de cada uno viene elegida.')
                ->addActionLabel('Agregar extra')
                ->collapsible()
                ->itemLabel(fn (array $state) => $state['name'] ?? null)
                ->defaultItems(0)
                ->schema([
                    TextInput::make('name')->label('Nombre del extra')->placeholder('Madera')->required()->maxLength(60),
                    Repeater::make('choices')
                        ->label('Opciones')
                        ->addActionLabel('Agregar opción')
                        ->minItems(1)
                        ->schema([
                            Grid::make(3)->schema([
                                TextInput::make('name')->label('Opción')->placeholder('Cedro')->required()->maxLength(60),
                                ...$prices(),
                            ]),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('name')->label('Opción')->description(fn (PurchaseOption $r) => $r->description),
                TextColumn::make('price_pen')->label('Soles')->formatStateUsing(fn ($state) => (float) $state > 0 ? 'S/ '.number_format((float) $state, 2) : 'Incluido'),
                TextColumn::make('price_usd')->label('Dólares')->formatStateUsing(fn ($state) => (float) $state > 0 ? 'USD '.number_format((float) $state, 2) : 'Incluido'),
                IconColumn::make('ships_international')->label('Fuera del Perú')->boolean()->alignCenter(),
                TextColumn::make('extras')->label('Extras')->state(fn (PurchaseOption $r) => collect($r->extras ?? [])->pluck('name')->all())->badge()->color('gray'),
                TextColumn::make('supports')->label('Soportes')->badge()->color('gray')->placeholder('Todos'),
                ToggleColumn::make('is_active')->label('Activa'),
            ])
            ->recordActions([
                EditAction::make()->modalWidth(Width::FourExtraLarge),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePurchaseOptions::route('/')];
    }
}
