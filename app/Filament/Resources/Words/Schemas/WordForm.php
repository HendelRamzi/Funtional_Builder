<?php

namespace App\Filament\Resources\Words\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class WordForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->schema([
                // La composition du document reste isolée dans la page de prototype.
                TextInput::make('definition')
                    ->label(__('Libellé'))
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),
            ]);
    }
}
