<?php

namespace App\Filament\Resources\Artists\Tables;

use App\Filament\Resources\Artists\ReviewActions;
use App\Filament\Resources\Artists\Schemas\ArtistStatus;
use App\Models\Artist;
use App\Support\Disks;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ArtistsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'category'])->withCount('artworks'))
            ->columns([
                ImageColumn::make('photo')
                    ->label('')
                    ->circular()
                    ->getStateUsing(fn (Artist $record) => Disks::absoluteUrl($record->photo_url)),
                TextColumn::make('name')
                    ->label('Artista')
                    ->description(fn (Artist $record) => $record->artistic_name)
                    ->searchable(['name', 'artistic_name'])
                    ->sortable(),
                TextColumn::make('user.email')
                    ->label('Cuenta')
                    ->placeholder('Sin cuenta')
                    ->toggleable(),
                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => Artist::STATUS_LABELS[$state] ?? $state)
                    ->color(fn (string $state) => ArtistStatus::color($state))
                    ->sortable(),
                TextColumn::make('category.name')
                    ->label('Categoría')
                    ->badge()
                    ->color('gray')
                    ->placeholder('Sin categoría'),
                TextColumn::make('artworks_count')
                    ->label('Obras')
                    ->numeric()
                    ->sortable(),
                IconColumn::make('featured')
                    ->label('Destacado')
                    ->boolean()
                    ->toggleable(),
                TextColumn::make('updated_at')
                    ->label('Actualizado')
                    ->since()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Estado')
                    ->options(Artist::STATUS_LABELS),
                SelectFilter::make('artist_category_id')
                    ->label('Categoría')
                    ->relationship('category', 'name'),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make(ReviewActions::all())
                    ->label('Revisar')
                    ->button(),
            ]);
    }
}
