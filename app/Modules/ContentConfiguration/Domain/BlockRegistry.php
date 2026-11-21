<?php

namespace App\Modules\ContentConfiguration\Domain;

/** Catalogue fermé : aucune configuration ne peut déclarer du PHP ou un bloc inconnu. */
final class BlockRegistry
{
    /** Capacité technique actuelle ; la profondeur choisie est propre à chaque groupe. */
    public const MAX_LIST_DEPTH = 6;

    /** @return array<string, string> */
    public function options(): array
    {
        $options = [];
        foreach (BlockType::cases() as $type) {
            $options[$type->value] = $type->label();
        }

        return $options;
    }
}
