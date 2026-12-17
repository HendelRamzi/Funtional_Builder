<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElementVersion;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;

/** Retrouve l'action d'une ligne, même quand son journal est porté par la rubrique. */
final class RevisionBadgeActivity
{
    public function __construct(private RevisionContent $content) {}

    public function forRevision(DocumentRevision $revision, int $saveVersion): array
    {
        $events = $revision->changes()->reorder('id', 'desc')
            ->where('save_version', '<=', $saveVersion)
            ->whereIn('operation', ['added', 'modified', 'deleted', 'restored'])
            ->with(['author:id,name', 'previousVersion:id,element_id,payload', 'newVersion:id,element_id,payload'])
            ->get();
        $activity = [];
        foreach ($events as $event) {
            $before = $this->rows($event->previousVersion);
            $after = $this->rows($event->newVersion);
            $date = $event->created_at?->format(__('d/m/Y à H:i T')) ?? __('Date inconnue');
            $tooltip = ($event->author?->name ?? __('Auteur inconnu')).' · '.$date;

            if ($before === [] && $after === []) {
                $status = $event->operation === 'restored' ? 'added' : $event->operation;
                $activity[$event->element_id]['actions'][$status] ??= $tooltip;

                continue;
            }

            foreach (array_keys($before + $after) as $id) {
                $old = $this->activeValues($before[$id] ?? null);
                $new = $this->activeValues($after[$id] ?? null);
                if (! array_key_exists('values', $activity[$id] ?? [])) {
                    $activity[$id]['values'] = $new;
                }
                if ($old === $new) {
                    continue;
                }

                $status = $new === null ? 'deleted' : ($old === null ? 'added' : 'modified');
                $activity[$id]['actions'][$status] ??= $tooltip;
                if ($status === 'modified') {
                    foreach (array_diff_assoc($new, $old) as $field => $value) {
                        $activity[$id]['fields'][$field] ??= $tooltip;
                    }
                }
            }
        }

        return $activity;
    }

    private function rows(?DocumentElementVersion $version): array
    {
        if ($version === null) {
            return [];
        }

        $rows = $this->content->index(['id' => $version->element_id, ...$version->payload]);
        foreach ($rows as $row) {
            foreach ($row['alarms'] ?? [] as $alarm) {
                $rows[$alarm['id']]['_badge_unit'] = $row['unit'] ?? '%';
            }
        }

        return $rows;
    }

    private function activeValues(?array $row): ?array
    {
        if ($row === null || filled($row['deleted_at'] ?? null)) {
            return null;
        }

        return array_map(
            fn (mixed $value): string => (string) $value,
            array_filter(
                array_diff_key($row, array_flip(['id', 'deleted_at', 'deleted_by', 'deleted_individually'])),
                fn (mixed $value): bool => is_scalar($value) || $value === null,
            ),
        );
    }

    public static function tooltip(array $entry, array $row, string $status, ?string $field): ?string
    {
        if (array_key_exists('values', $entry)) {
            $values = $entry['values'];
            if (($values === null) !== ($status === 'deleted')) {
                return 'Action non enregistrée';
            }
            if ($status === 'modified') {
                $check = $field === null ? array_intersect_key($values, $row) : array_intersect_key($values, [$field => true]);
                foreach ($check as $key => $value) {
                    if ((string) ($row[$key] ?? null) !== $value) {
                        return 'Action non enregistrée';
                    }
                }
            }
        }

        return $status === 'modified' && $field !== null
            ? ($entry['fields'][$field] ?? $entry['actions'][$status] ?? null)
            : ($entry['actions'][$status] ?? null);
    }
}
