<?php

namespace App\Filament\Resources\Users\Tables;

use App\Models\Role;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Correo')
                    ->searchable(),
                TextColumn::make('role')
                    ->label('Rol')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => Role::options()[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        User::ROLE_ADMIN => 'primary',
                        User::ROLE_ARTISTA => 'info',
                        default => 'gray',
                    }),
                ToggleColumn::make('is_active')
                    ->label('Activa')
                    ->disabled(fn (User $record) => $record->is(auth()->user())),
                TextColumn::make('created_at')
                    ->label('Registro')
                    ->date('d/m/Y')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->label('Rol')
                    ->options(fn () => Role::options()),
                TernaryFilter::make('is_active')
                    ->label('Cuenta')
                    ->trueLabel('Activas')
                    ->falseLabel('Desactivadas'),
            ])
            ->recordActions([
                // Cada persona crea su contraseña: nadie del equipo la conoce ni la envía por chat.
                Action::make('accessLink')
                    ->label('Enlace de acceso')
                    ->icon(Heroicon::OutlinedKey)
                    ->color('gray')
                    ->visible(fn (User $record) => $record->is_active && (! $record->isAdmin() || auth()->user()->isAdmin()))
                    ->modalHeading(fn (User $record) => "Enlace de acceso de {$record->name}")
                    ->modalDescription('Cópialo y envíaselo solo a esa persona: con él crea su contraseña. Vale una hora y un solo uso. Si abres esta ventana otra vez, el anterior deja de servir.')
                    ->fillForm(fn (User $record) => ['email' => $record->email, 'link' => $record->passwordLink()])
                    ->schema([
                        TextInput::make('email')->label('Correo con el que ingresa')->readOnly()->copyable(),
                        TextInput::make('link')->label('Enlace')->readOnly()->copyable(),
                    ])
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar'),
                EditAction::make(),
            ]);
    }
}
