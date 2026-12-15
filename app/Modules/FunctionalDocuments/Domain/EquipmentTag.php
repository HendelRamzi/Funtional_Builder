<?php

namespace App\Modules\FunctionalDocuments\Domain;

use Illuminate\Support\Str;

final class EquipmentTag
{
    public static function key(string $section, ?string $tag, ?string $description): ?string
    {
        $tag = mb_strtolower(trim($tag ?? ''));
        if ($tag === '') {
            return null;
        }

        if (self::isPulsador($section, $tag) && ($description = Str::squish($description ?? '')) !== '') {
            // La description peut dépasser la taille de l'index MySQL.
            return 'otros:pulsador:'.hash('sha256', mb_strtolower($description));
        }

        return $tag;
    }

    public static function label(string $section, string $tag, ?string $description): string
    {
        return self::isPulsador($section, $tag) && ($description = Str::squish($description ?? '')) !== ''
            ? $tag.' · '.$description
            : $tag;
    }

    private static function isPulsador(string $section, string $tag): bool
    {
        return $section === 'otros' && strcasecmp(trim($tag), 'pulsador') === 0;
    }
}
