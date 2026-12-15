<?php

namespace App\Modules\FunctionalDocuments\Domain;

use Illuminate\Support\Str;

final class EquipmentTag
{
    private const array DESCRIPTION_TAGS = ['pulsador', 'secuencia', 'selector'];

    public static function key(string $section, ?string $tag, ?string $description): ?string
    {
        $tag = mb_strtolower(trim($tag ?? ''));
        if ($tag === '') {
            return null;
        }

        if (self::usesDescription($section, $tag) && ($description = Str::squish($description ?? '')) !== '') {
            // La description peut dépasser la taille de l'index MySQL.
            return $section.':'.$tag.':'.hash('sha256', mb_strtolower($description));
        }

        return $tag;
    }

    public static function label(string $section, string $tag, ?string $description): string
    {
        return self::usesDescription($section, $tag) && ($description = Str::squish($description ?? '')) !== ''
            ? $tag.' · '.$description
            : $tag;
    }

    public static function usesDescription(string $section, string $tag): bool
    {
        return $section === 'otros' && in_array(strtolower(trim($tag)), self::DESCRIPTION_TAGS, true);
    }
}
