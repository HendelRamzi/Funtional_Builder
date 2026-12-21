<?php

namespace App\Modules\ContentConfiguration\Domain;

/** Rubrique interne sans entrée dans le catalogue des rubriques configurables. */
final class EquipmentText
{
    public const int ID = 0;

    public const string BLOCK = 'rubric_0';

    public const string GROUP = 'body';

    public const string LABEL = 'Texte d’équipement';

    public static function definition(): array
    {
        return [
            'id' => self::ID,
            'label' => self::LABEL,
            'groups' => [[
                'key' => self::GROUP, 'label' => null, 'allowed_blocks' => ['paragraph'],
                'item_format' => 'text', 'required' => true, 'max_depth' => 2, 'max_text_length' => 10000,
            ]],
        ];
    }
}
