<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentChange;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElement;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElementVersion;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use Illuminate\Pagination\Paginator;

/** Lit les sauvegardes de la rubrique jusqu'à la révision consultée. */
final class ReadRubricHistory
{
    private const array FIELD_LABELS = [
        'text' => 'Texte',
        'description' => 'Description',
        'code' => 'Code',
        'value' => 'Valeur',
        'delay' => 'Retard (s)',
        'delay_enabled' => 'Retard activé',
        'unit' => 'Unité',
        'show_bullet' => 'Afficher la puce',
    ];

    public function handle(DocumentRevision $revision, DocumentElement $rubric): Paginator
    {
        return DocumentChange::where('element_id', $rubric->id)
            ->whereHas('revision', fn ($query) => $query
                ->where('functional_document_id', $revision->functional_document_id)
                ->where('id', '<=', $revision->id))
            ->with([
                'author:id,name', 'revision:id,numbering_scheme,sequence_number',
                'previousVersion.definition:id,definition', 'newVersion.definition:id,definition',
            ])
            ->orderByDesc('id')
            ->simplePaginate(8, pageName: 'rubricHistoryPage')
            ->through($this->event(...));
    }

    private function event(DocumentChange $event): array
    {
        $before = $this->rows($event->previousVersion, $event->details['before'] ?? null);
        $after = $this->rows($event->newVersion, $event->details['after'] ?? null);
        $changes = [];
        foreach (array_keys($after + $before) as $key) {
            $old = $before[$key] ?? null;
            $new = $after[$key] ?? null;
            $oldActive = $old !== null && ! $old['deleted'];
            $newActive = $new !== null && ! $new['deleted'];
            if (! $oldActive && ! $newActive) {
                continue;
            }

            $previous = $oldActive ? $old['fields'] : [];
            $next = $newActive ? $new['fields'] : [];
            if ($oldActive && $newActive && $old['location'] !== $new['location']) {
                $previous['Emplacement'] = $old['location'];
                $next['Emplacement'] = $new['location'];
            }
            $fields = $this->changedFields($previous, $next);
            if ($fields !== [] || $oldActive !== $newActive) {
                $changes[] = [
                    'label' => $newActive ? $new['label'] : $old['label'],
                    'operation' => ! $newActive ? 'deleted' : ($oldActive ? 'modified' : ($old === null ? 'added' : 'restored')),
                    'fields' => $fields,
                ];
            }
        }

        $oldPosition = $event->details['previous_position'] ?? null;
        $newPosition = $event->details['position'] ?? null;
        if ($oldPosition !== null && $newPosition !== null && $oldPosition !== $newPosition) {
            $changes[] = ['label' => __('Ordre de la rubrique'), 'operation' => 'moved', 'fields' => [
                ['label' => __('Position'), 'before' => (string) ($oldPosition + 1), 'after' => (string) ($newPosition + 1)],
            ]];
        }
        if ($event->previousVersion && $event->newVersion
            && $event->previousVersion->definition_version_id !== $event->newVersion->definition_version_id) {
            $changes[] = ['label' => __('Configuration de la rubrique'), 'operation' => 'modified', 'fields' => []];
        }

        return [
            'id' => $event->id,
            'author' => $event->author?->name ?? __('Auteur inconnu'),
            'date' => $event->created_at,
            'revision' => $event->revision->label,
            'importedFile' => $event->details['word_import'] ?? null,
            'operation' => $event->operation,
            'changes' => $changes,
        ];
    }

    private function rows(?DocumentElementVersion $version, mixed $legacy): array
    {
        $payload = $version?->payload ?? (is_array($legacy) ? $legacy : []);
        if (! isset($payload['content'])) {
            $fields = $this->fields($payload);
            if (is_scalar($legacy) && $version === null) {
                $fields['Valeur'] = $this->displayValue($legacy);
            }

            return $fields === [] ? [] : ['legacy' => ['label' => __('Contenu'), 'location' => __('Contenu'), 'deleted' => false, 'fields' => $fields]];
        }

        $groups = array_column($version?->definition?->definition['groups'] ?? [], 'label', 'key');
        $rows = [];
        foreach ($payload['content'] as $group => $blocks) {
            $title = filled($groups[$group] ?? null) ? $groups[$group] : (in_array($group, ['body', 'content'], true) ? __('Contenu') : $group);
            foreach (array_values($blocks) as $index => $block) {
                $data = $block['data'] ?? [];
                $key = $data['id'] ?? $data['_tracking_id'] ?? $group.':'.$index;
                $rows[$key] = ['label' => $title, 'location' => $title, 'deleted' => false, 'fields' => $this->fields($data)];
                $rows += $this->listRows($data['items'] ?? [], $title, $key);
                $rows += $this->listRows($data['alarms'] ?? [], $title, $key, alarms: true);
            }
        }

        return $rows;
    }

    private function listRows(array $items, string $title, string $parent, string $prefix = '', bool $alarms = false, bool $parentDeleted = false): array
    {
        $rows = [];
        $position = 0;
        foreach (array_values($items) as $index => $item) {
            $deleted = $parentDeleted || filled($item['deleted_at'] ?? null);
            if (! $deleted) {
                $position++;
            }
            $number = $prefix.($deleted ? $position + 1 : $position);
            $key = $item['id'] ?? $item['_tracking_id'] ?? $parent.':'.$index;
            $label = $alarms ? 'Alarme '.($item['code'] ?? $number) : 'Élément '.$number;
            $rows[$key] = [
                'label' => $title.' · '.$label,
                'location' => $title.' · '.$number,
                'deleted' => $deleted,
                'fields' => $this->fields($item),
            ];
            $rows += $this->listRows($item['children'] ?? [], $title, $key, $number.'.', parentDeleted: $deleted);
        }

        return $rows;
    }

    private function fields(array $row): array
    {
        $fields = [];
        foreach (self::FIELD_LABELS as $field => $label) {
            $value = $row[$field] ?? null;
            if (is_scalar($value) || ($value === null && array_key_exists($field, $row))) {
                $fields[__($label)] = $value === null ? '' : $this->displayValue($value);
            }
        }

        return $fields;
    }

    private function displayValue(string|int|float|bool $value): string
    {
        return is_bool($value) ? ($value ? __('Oui') : __('Non')) : (string) $value;
    }

    private function changedFields(array $before, array $after): array
    {
        $fields = [];
        foreach (array_keys($after + $before) as $label) {
            $old = $before[$label] ?? null;
            $new = $after[$label] ?? null;
            if ($old !== $new) {
                $fields[] = ['label' => $label, 'before' => $old, 'after' => $new];
            }
        }

        return $fields;
    }
}
