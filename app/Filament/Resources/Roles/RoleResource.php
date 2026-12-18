<?php

namespace App\Filament\Resources\Roles;

use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Models\Role;
use App\Support\Permisos;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Roles y permisos del panel único. El administrador crea roles (por ejemplo, «Revisor»)
 * y marca qué puede hacer cada uno; luego los asigna en «Usuarios». El catálogo de
 * permisos está en App\Support\Permisos.
 */
class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $recordTitleAttribute = 'label';

    protected static ?string $slug = 'roles';

    protected static ?string $modelLabel = 'rol';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $pluralModelLabel = 'Roles';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()
                ->columns(2)
                ->schema([
                    TextInput::make('label')
                        ->label('Nombre')
                        ->placeholder('Revisor')
                        ->required()
                        ->maxLength(100)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (?string $state, $set, string $operation) => $operation === 'create'
                            ? $set('name', str($state)->slug('_')->limit(50, '')->toString())
                            : null),
                    TextInput::make('name')
                        ->label('Identificador')
                        ->helperText('Se usa internamente; no cambia después de crear el rol.')
                        ->required()
                        ->maxLength(50)
                        ->regex('/^[a-z0-9_]+$/')
                        ->validationMessages(['regex' => 'Solo minúsculas, números y guiones bajos.'])
                        ->unique(ignoreRecord: true)
                        ->disabledOn('edit'),
                ]),
            Section::make('Permisos')
                ->description('Lo que ve y puede hacer en el panel quien tenga este rol.')
                ->schema([
                    TextEntry::make('admin_note')
                        ->hiddenLabel()
                        ->state('El administrador tiene siempre todos los permisos, para que el panel nunca se quede sin alguien que lo gestione.')
                        ->visible(fn (?Role $record) => (bool) $record?->isAdmin()),
                    CheckboxList::make('permissions')
                        ->hiddenLabel()
                        ->options(self::permissionOptions())
                        ->descriptions(self::permissionDescriptions())
                        ->columns(2)
                        ->bulkToggleable()
                        ->hidden(fn (?Role $record) => (bool) $record?->isAdmin()),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->columns([
                TextColumn::make('label')
                    ->label('Rol')
                    ->description(fn (Role $record) => $record->isSystem() ? 'Del sistema' : null)
                    ->searchable(),
                TextColumn::make('users_count')
                    ->label('Usuarios')
                    ->counts('users')
                    ->alignCenter(),
                TextColumn::make('permissions')
                    ->label('Permisos')
                    ->state(fn (Role $record) => $record->isAdmin()
                        ? ['Todos']
                        : array_map(Permisos::label(...), $record->permissions ?? []))
                    ->badge()
                    ->color('gray')
                    ->limitList(4)
                    ->expandableLimitedList(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    /** @return array<string, string> «Grupo · permiso», en el orden del catálogo. */
    private static function permissionOptions(): array
    {
        $options = [];
        foreach (Permisos::GRUPOS as $grupo => $permisos) {
            foreach ($permisos as $permiso => [$label]) {
                $options[$permiso] = "{$grupo} · {$label}";
            }
        }

        return $options;
    }

    /** @return array<string, string> */
    private static function permissionDescriptions(): array
    {
        return collect(Permisos::GRUPOS)
            ->flatMap(fn (array $permisos) => array_map(fn (array $p) => $p[1], $permisos))
            ->filter()
            ->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }
}
