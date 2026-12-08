<?php

namespace App\Modules\ContentConfiguration\Application;

/** Retire uniquement les propositions vides de l'interface, jamais une ligne saisie. */
final class NormalizeListInput
{
    public static function isPlaceholder(array $row): bool
    {
        if (! ($row['_placeholder'] ?? false) || trim((string) ($row['text'] ?? '')) !== '') {
            return false;
        }
        foreach ($row['children'] ?? [] as $child) {
            if (! self::isPlaceholder($child)) {
                return false;
            }
        }

        return true;
    }

    public static function clean(array $state): array
    {
        unset($state['_placeholder']);
        foreach ($state as $key => $value) {
            if (! is_array($value)) {
                continue;
            }
            if (in_array($key, ['items', 'children'], true)) {
                $value = array_filter($value, fn (mixed $row): bool => ! is_array($row) || ! self::isPlaceholder($row));
            }
            $state[$key] = self::clean($value);
        }

        return $state;
    }
}
