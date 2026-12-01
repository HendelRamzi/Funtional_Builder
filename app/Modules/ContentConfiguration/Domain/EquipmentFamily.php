<?php

namespace App\Modules\ContentConfiguration\Domain;

enum EquipmentFamily: string
{
    case Valve = 'valve';
    case Motor = 'motor';
    case Pid = 'pid';
    case Indicator = 'indicator';

    /** Reprend les quatre familles déjà présentes dans le formulaire de test. */
    public function label(): string
    {
        return match ($this) {
            self::Valve => 'Valves',
            self::Motor => 'Moteurs',
            self::Pid => 'Controladores',
            self::Indicator => 'Indicadores',
        };
    }

    /** Options communes aux sélecteurs, sans autoriser la création de familles. */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $family) {
            $options[$family->value] = $family->label();
        }

        return $options;
    }
}
