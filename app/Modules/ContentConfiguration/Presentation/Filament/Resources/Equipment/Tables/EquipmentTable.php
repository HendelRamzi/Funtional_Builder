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
                TextColumn::make('code')->label('Code')->searchable()->sortable(),
                TextColumn::make('label')->label('Libellé')->searchable()->sortable(),
                TextColumn::make('section.label')->label('Section'),
                TextColumn::make('rubrics_count')->counts('rubrics')->label('Rubriques'),
            ])
            ->filters([
                SelectFilter::make('section_code')->label('Section')->options(DocumentSectionType::withTrashed()->orderBy('id')->pluck('label', 'code')->all()),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->defaultSort('label');
    }
}
