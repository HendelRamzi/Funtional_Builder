<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment;

use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment\Pages\CreateEquipment;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment\Pages\EditEquipment;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment\Pages\ListEquipment;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment\Schemas\EquipmentForm;
use App\Modules\ContentConfiguration\Presentation\Filament\Resources\Equipment\Tables\EquipmentTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/** Administration des types configurables, distincts des équipements documentaires. */
class EquipmentResource extends Resource
{
    protected static ?string $model = Equipment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'label';

    protected static ?string $modelLabel = 'type d’équipement';

    protected static ?string $pluralModelLabel = 'Types d’équipement';

    protected static string|UnitEnum|null $navigationGroup = 'Configuration du contenu';

    protected static ?string $slug = 'equipment-types';

    public static function form(Schema $schema): Schema
    {
        return EquipmentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return EquipmentTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEquipment::route('/'),
            'create' => CreateEquipment::route('/create'),
            'edit' => EditEquipment::route('/{record}/edit'),
        ];
    }
}
