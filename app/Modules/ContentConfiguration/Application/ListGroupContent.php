<?php

namespace App\Modules\ContentConfiguration\Application;

/** Détecte le contenu réel d'une liste sans compter les propositions de saisie. */
final class ListGroupContent
{
    /** @param array<string, mixed> $deleted Identifiants retirés dans le constructeur. */
    public static function hasContent(array $blocks, array $deleted = [], bool $includeDeleted = false): bool
    {
        foreach ($blocks as $block) {
            if (! is_array($block) || ! is_array($block['data'] ?? [])) {
                continue;
            }
            $data = $block['data'] ?? [];
            if (self::hasRows($data['items'] ?? $data['alarms'] ?? [], $deleted, $includeDeleted)) {
                return true;
            }
        }

        return false;
    }

    private static function hasRows(mixed $rows, array $deleted, bool $includeDeleted): bool
    {
        if (! is_array($rows)) {
            return false;
        }
        foreach ($rows as $row) {
            if (! is_array($row) || NormalizeListInput::isPlaceholder($row)) {
                continue;
            }
            $id = $row['_tracking_id'] ?? $row['id'] ?? '';
            if (! $includeDeleted && (isset($deleted[$id]) || filled($row['deleted_at'] ?? null))) {
                continue;
            }
            foreach (['text', 'value', 'description', 'code'] as $field) {
                if (filled(trim((string) ($row[$field] ?? '')))) {
                    return true;
                }
            }
            if (self::hasRows($row['children'] ?? [], $deleted, $includeDeleted)) {
                return true;
            }
        }

        return false;
    }
}
