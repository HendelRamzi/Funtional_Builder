<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment\Tables;

use App\Modules\ContentConfiguration\Domain\EquipmentFamily;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class EquipmentTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Code')->searchable()->sortable(),
                TextColumn::make('label')->label('Libellé')->searchable()->sortable(),
                TextColumn::make('family_code')->label('Famille')
                    ->formatStateUsing(fn (EquipmentFamily $state): string => $state->label()),
                TextColumn::make('rubrics_count')->counts('rubrics')->label('Rubriques'),
            ])
            ->filters([
                SelectFilter::make('family_code')->label('Famille')->options(EquipmentFamily::options()),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->defaultSort('label');
    }
}
