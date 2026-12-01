<?php

namespace App\Modules\FunctionalDocuments\Domain;

/** Contrat sémantique versionné : aucune clé de composant Filament ni HTML d'interface. */
final readonly class DocumentContent
{
    public function __construct(public array $sections, public int $schemaVersion = 1, public array $metadata = []) {}

    public function toArray(): array
    {
        return ['schema_version' => $this->schemaVersion, 'metadata' => $this->metadata, 'sections' => $this->sections];
    }

    /** Marques sémantiques pour un exporteur : aucune balise HTML ni dépendance à Filament. */
    public function changesAgainst(self $reference): array
    {
        $index = function (array $tree) use (&$index): array {
            $nodes = [];
            if (isset($tree['id']) && is_string($tree['id']) && preg_match('/^[a-f0-9-]{36}$/i', $tree['id'])) {
                $nodes[$tree['id']] = array_diff_key($tree, array_flip(['equipments', 'rubrics', 'content', 'items', 'alarms', 'children']));
            }
            foreach ($tree as $value) {
                if (is_array($value)) {
                    $nodes += $index($value);
                }
            }

            return $nodes;
        };
        $before = $index($reference->toArray());
        $after = $index($this->toArray());
        $changes = [];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $id) {
            $old = $before[$id] ?? null;
            $new = $after[$id] ?? null;
            if ($old === $new) {
                continue;
            }
            if ($old === null && ($new['deleted_at'] ?? null)) {
                continue;
            }
            $changes[$id] = ['operation' => $old === null ? 'added' : ($new === null || ($new['deleted_at'] ?? null) ? 'deleted' : 'modified'), 'before' => $old, 'after' => $new];
        }

        return $changes;
    }
}
