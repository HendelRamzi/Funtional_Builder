<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment\Tables;

use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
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
                TextColumn::make('code')->label(__('Code'))->searchable()->sortable(),
                TextColumn::make('label')->label(__('Libellé'))->searchable()->sortable(),
                TextColumn::make('section.label')->label(__('Section')),
                TextColumn::make('rubrics_count')->counts('rubrics')->label(__('Rubriques')),
            ])
            ->filters([
                SelectFilter::make('section_code')->label(__('Section'))->options(DocumentSectionType::withTrashed()->inCatalogueOrder()->pluck('label', 'code')->all()),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->defaultSort('label');
    }
}
