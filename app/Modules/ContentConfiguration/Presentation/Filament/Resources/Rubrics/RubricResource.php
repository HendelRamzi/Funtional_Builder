<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics;

use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Pages\CreateRubric;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Pages\EditRubric;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Pages\ListRubrics;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Schemas\RubricForm;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Rubrics\Tables\RubricsTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/** Administration des définitions réutilisables du module. */
class RubricResource extends Resource
{
    protected static ?string $model = Rubric::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'label';

    public static function form(Schema $schema): Schema
    {
        return RubricForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RubricsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRubrics::route('/'),
            'create' => CreateRubric::route('/create'),
            'edit' => EditRubric::route('/{record}/edit'),
        ];
    }

    public static function getModelLabel(): string
    {
        return __('rubrique');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Rubriques');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('Configuration du contenu');
    }
}
