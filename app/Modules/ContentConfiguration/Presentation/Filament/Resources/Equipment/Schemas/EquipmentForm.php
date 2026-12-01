<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment\Schemas;

use App\Modules\ContentConfiguration\Domain\EquipmentFamily;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

/** L'ordre du Repeater devient l'ordre des rubriques proposées à l'ingénieur. */
class EquipmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')->label('Code')->required()->maxLength(100)->unique(ignoreRecord: true),
                TextInput::make('label')->label('Libellé')->required()->maxLength(255),
                Select::make('family_code')->label('Famille')->options(EquipmentFamily::options())
                    ->required()->live()->columnSpanFull(),
                Repeater::make('rubric_selection')->label('Rubriques proposées, dans cet ordre')->schema([
                    Select::make('rubric_id')->label('Rubrique')->required()->searchable()
                        ->options(fn (Get $get): array => Rubric::query()
                            ->where(fn (Builder $query): Builder => $query->where('family_scope', 'all')
                                ->orWhereHas('families', fn (Builder $families): Builder => $families->where('family_code', $get('../../family_code'))))
                            ->orderBy('label')->pluck('label', 'id')->all())
                        ->distinct()->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                ])->defaultItems(0)->reorderableWithButtons()->addActionLabel('Associer une rubrique')
                    ->columnSpanFull(),
            ]);
    }
}
