<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment\Schemas;

use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\GridDirection;
use Illuminate\Database\Eloquent\Builder;

class EquipmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')->label(__('Code'))->required()->maxLength(100)->unique(ignoreRecord: true),
                TextInput::make('label')->label(__('Libellé'))->required()->maxLength(255),
                Select::make('section_code')->label(__('Section'))->options(fn (?Equipment $record): array => DocumentSectionType::options($record?->section_code))
                    ->required()->live()
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                        $selected = $get('rubric_selection') ?? [];
                        $available = array_keys(self::rubricOptions($state));

                        $set('rubric_selection', array_values(array_intersect($selected, $available)));
                    })
                    ->columnSpanFull(),
                Toggle::make('allows_equipment_text')->label(__('Autoriser le texte d’équipement'))
                    ->default(true)
                    ->helperText(__('Permet d’ajouter un texte sous le tag, avant les rubriques.'))->columnSpanFull(),
                CheckboxList::make('rubric_selection')->label(__('Rubriques proposées'))
                    ->helperText(__('Les rubriques cochées s’ajoutent dans l’ordre de sélection.'))
                    ->options(fn (Get $get): array => self::rubricOptions($get('section_code')))
                    ->searchable()
                    ->columns(['md' => 3])
                    ->gridDirection(GridDirection::Row)
                    ->dehydrateStateUsing(fn (array $state): array => array_map(
                        fn (int|string $id): array => ['rubric_id' => $id],
                        $state,
                    ))
                    ->columnSpanFull(),
            ]);
    }

    private static function rubricOptions(?string $sectionCode): array
    {
        return Rubric::query()
            ->where(fn (Builder $query): Builder => $query->where('section_scope', 'all')
                ->orWhereHas('sections', fn (Builder $sections): Builder => $sections->where('section_code', $sectionCode)))
            ->orderBy('label')->orderBy('id')->pluck('label', 'id')->all();
    }
}
