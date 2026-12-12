<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment\Schemas;

use App\Modules\ContentConfiguration\Domain\EquipmentFamily;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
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
                TextInput::make('code')->label('Code')->required()->maxLength(100)->unique(ignoreRecord: true),
                TextInput::make('label')->label('Libellé')->required()->maxLength(255),
                Select::make('family_code')->label('Famille')->options(EquipmentFamily::options())
                    ->required()->live()
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                        $selected = $get('rubric_selection') ?? [];
                        $available = array_keys(self::rubricOptions($state));

                        $set('rubric_selection', array_values(array_intersect($selected, $available)));
                    })
                    ->columnSpanFull(),
                CheckboxList::make('rubric_selection')->label('Rubriques proposées')
                    ->helperText('Les rubriques cochées s’ajoutent dans l’ordre de sélection.')
                    ->options(fn (Get $get): array => self::rubricOptions($get('family_code')))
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

    private static function rubricOptions(?string $family): array
    {
        return Rubric::query()
            ->where(fn (Builder $query): Builder => $query->where('family_scope', 'all')
                ->orWhereHas('families', fn (Builder $families): Builder => $families->where('family_code', $family)))
            ->orderBy('label')->orderBy('id')->pluck('label', 'id')->all();
    }
}
