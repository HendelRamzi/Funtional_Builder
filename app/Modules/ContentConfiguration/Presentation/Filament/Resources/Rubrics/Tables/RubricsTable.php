<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RubricsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('label')->label('Libellé')->searchable()->sortable(),
                TextColumn::make('section_scope')->label('Disponibilité')
                    ->formatStateUsing(fn ($state): string => $state->value === 'all' ? 'Toutes les sections' : 'Sections sélectionnées'),
                TextColumn::make('equipments_count')->counts('equipments')->label('Types associés'),
            ])
            ->filters([
                SelectFilter::make('section_scope')->label('Disponibilité')
                    ->options(['all' => 'Toutes les sections', 'restricted' => 'Sections sélectionnées']),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->inCatalogueOrder());
    }
}
