<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Modules\FunctionalDocuments\Domain\EquipmentTag;
use Illuminate\Validation\ValidationException;

/** Fusion à trois versions. Les identifiants persistants restent attachés à leur parent. */
final class MergeWordRevision
{
    private array $changes = [];

    private array $deleted = [];

    private array $matches = [];

    private array $deletionProtection = [];

    private array $captions = [];

    private array $rubricLabels = [];

    private array $sectionLabels = [];

    private array $optionalGroups = [];

    public function withLabels(array $sections, array $rubrics, array $optionalGroups = []): void
    {
        $this->sectionLabels = $sections;
        $this->rubricLabels = $rubrics;
        $this->optionalGroups = $optionalGroups;
    }

    public function plan(array $base, array $draft, array $word, array $deleted, bool $complete, array $matches = [], array $choices = [], array $deletionProtection = []): array
    {
        $this->changes = $this->matches = $this->captions = [];
        $this->deleted = $deleted;
        $this->deletionProtection = $deletionProtection;
        $sections = $this->mergeRows('section', $base['sections'], $draft['sections'], $word['sections'], [], '', $complete, $matches, $choices);

        return ['state' => ['sections' => $sections], 'deleted' => $this->deleted, 'changes' => $this->changes, 'matches' => $this->matches];
    }

    private function mergeRows(string $kind, array $base, array $draft, array $word, array $path, string $section, bool $complete, array $matches, array $choices): array
    {
        $base = $this->byId($kind, $base);
        $draft = $this->byId($kind, $draft);
        $known = $draft + $base;
        $byKey = [];
        foreach ($draft as $id => $row) {
            $byKey[$this->key($kind, $row, $section)][] = $id;
        }
        foreach ($base as $id => $row) {
            $key = $this->key($kind, $row, $section);
            if (! in_array($id, $byKey[$key] ?? [], true)) {
                $byKey[$key][] = $id;
            }
        }

        $paired = $used = [];
        foreach ($word as $index => $row) {
            foreach ($byKey[$this->key($kind, $row, $section)] ?? [] as $id) {
                if (! isset($used[$id])) {
                    $paired[$index] = $id;
                    $used[$id] = true;
                    break;
                }
            }
        }

        // Une correction univoque sur une liste conserve l'identifiant de la ligne.
        if ($kind === 'item' && count($word) === count($base) && count($base) - count($paired) === 1) {
            $remaining = array_diff_key($base, $used);
            if (count($remaining) === 1) {
                $index = array_key_first(array_diff_key($word, $paired));
                $paired[$index] = $id = array_key_first($remaining);
                $used[$id] = true;
            }
        }

        foreach ($word as $index => $row) {
            $wordId = $this->id($kind, $row);
            if ($kind === 'equipment' && ! isset($paired[$index])) {
                $available = array_diff_key($known, $used);
                if ($available !== []) {
                    $this->matches[$wordId] = [
                        'label' => $this->label($kind, $row, $section),
                        'options' => ['new' => __('Ajouter un équipement')] + array_map(fn (array $candidate): string => $this->label($kind, $candidate, $section), $available),
                    ];
                }
                $selected = $matches[$wordId] ?? 'new';
                if ($selected !== 'new') {
                    if (! isset($available[$selected])) {
                        throw ValidationException::withMessages(['import' => __('Choisissez des équipements de destination distincts dans la même section.')]);
                    }
                    $paired[$index] = $selected;
                    $used[$selected] = true;
                }
            }
            $id = $paired[$index] ?? $wordId;
            $prior = $base[$id] ?? null;
            $current = $draft[$id] ?? null;
            $label = $this->label($kind, $row, $section);
            $nextPath = [...$path, $id];
            $caption = $kind === 'equipment' ? $label : $this->caption($path, $label);
            $nextSection = $kind === 'section' ? $row['type'] : $section;
            $removeMissingChildren = $complete && ! isset($this->deletionProtection['sections'][$nextSection]);

            if ($current === null) {
                if ($prior !== null && $this->equal($prior, $row)) {
                    continue;
                }
                if ($this->record($nextPath, $caption, 'added', null, $row, $prior !== null, $choices)) {
                    $draft[$id] = $this->withId($kind, $row, $id);
                }

                continue;
            }

            if (isset($this->deleted[$id])) {
                if ($prior !== null && $this->equal($prior, $row)) {
                    continue;
                }
                if (! $this->record($nextPath, $caption, 'added', null, $row, true, $choices)) {
                    continue;
                }
                unset($this->deleted[$id]);
                // La décision de restaurer résout le conflit au niveau de ce bloc.
                $prior = $current;
            }

            $draft[$id] = $this->mergeNode($kind, $prior, $current, $row, $nextPath, $caption, $nextSection, $removeMissingChildren, $matches, $choices);
        }

        if ($complete && ($kind !== 'section' || ! ($this->deletionProtection['absent'] ?? false))) {
            foreach (array_diff_key($base, $used) as $id => $prior) {
                if (! isset($draft[$id]) || isset($this->deleted[$id])) {
                    continue;
                }
                $current = $draft[$id];
                $caption = $this->caption($path, $this->label($kind, $current, $section));
                if ($this->record([...$path, $id], $caption, 'deleted', $current, null, ! $this->equal($prior, $current), $choices)) {
                    $this->deleted[$id] = true;
                }
            }
        }

        return $draft;
    }

    private function mergeNode(string $kind, ?array $base, array $draft, array $word, array $path, string $label, string $section, bool $complete, array $matches, array $choices): array
    {
        $this->captions[implode('/', $path)] = $label;
        if ($kind === 'section') {
            $draft['data']['equipments'] = $this->mergeRows('equipment', $base['data']['equipments'] ?? [], $draft['data']['equipments'], $word['data']['equipments'], $path, $section, $complete, $matches, $choices);

            return $draft;
        }

        if ($kind === 'equipment') {
            $draft = $this->mergeFields($base, $draft, $word, ['tag' => 'Tag', 'description' => 'Description'], $path, $label, $choices, $complete);
            $draft['rubrics'] = $this->mergeRows('rubric', $base['rubrics'] ?? [], $draft['rubrics'], $word['rubrics'], $path, $section, $complete, $matches, $choices);

            return $draft;
        }

        if ($kind === 'rubric') {
            $groups = $draft['data']['content'];
            $optional = $this->optionalGroups[$draft['data']['_tracking_id']] ?? [];
            foreach ($word['data']['content'] as $group => $blocks) {
                $block = reset($blocks);
                if ($block === false) {
                    continue;
                }
                $current = $groups[$group][0] ?? null;
                $before = $base['data']['content'][$group][0] ?? null;
                $groupLabel = $label.' · '.$this->groupLabel($word['data']['rubric_id'], $group);
                if ($current === null) {
                    if (($before === null || ! $this->equal($before, $block))
                        && $this->record([...$path, $group], $groupLabel, 'added', null, $block, $before !== null, $choices)) {
                        $groups[$group] = [$block];
                    }

                    continue;
                }
                if ($current['type'] !== $block['type']) {
                    throw ValidationException::withMessages(['import' => __('Le format Word de :group ne correspond pas à celui de la révision.', ['group' => $groupLabel])]);
                }
                $blockId = $current['data']['_tracking_id'];
                if (isset($optional[$group], $this->deleted[$blockId])) {
                    if (($before !== null && $this->equal($before, $block))
                        || ! $this->record([...$path, $group], $groupLabel, 'added', null, $block, true, $choices)) {
                        continue;
                    }
                    unset($this->deleted[$blockId]);
                    $before = $current;
                }
                $groups[$group] = [$this->mergeNode('block', $before, $current, $block, [...$path, $group], $groupLabel, $section, $complete, $matches, $choices)];
            }
            if ($complete) {
                foreach (array_diff_key($base['data']['content'] ?? [], $word['data']['content']) as $group => $originalBlocks) {
                    $current = $groups[$group][0] ?? null;
                    if ($current === null) {
                        continue;
                    }
                    $groupLabel = $label.' · '.$this->groupLabel($word['data']['rubric_id'], $group);
                    if (isset($optional[$group])) {
                        $blockId = $current['data']['_tracking_id'];
                        if (! isset($this->deleted[$blockId])
                            && $this->record([...$path, $group], $groupLabel, 'deleted', $current, null, ! $this->equal($originalBlocks[0], $current), $choices)) {
                            $this->deleted[$blockId] = true;
                        }

                        continue;
                    }
                    $empty = $current;
                    foreach (['text', 'unit', 'items', 'alarms'] as $field) {
                        if (array_key_exists($field, $empty['data'])) {
                            $empty['data'][$field] = is_array($empty['data'][$field]) ? [] : null;
                        }
                    }
                    $groups[$group] = [$this->mergeNode('block', $originalBlocks[0], $current, $empty, [...$path, $group], $groupLabel, $section, true, $matches, $choices)];
                }
            }
            $draft['data']['content'] = $groups;

            return $draft;
        }

        if ($kind === 'block') {
            $draft['data'] = $this->mergeFields($base['data'] ?? null, $draft['data'], $word['data'], ['text' => 'Texte', 'unit' => 'Unité'], $path, $label, $choices, $complete);
            foreach (['items' => 'item', 'alarms' => 'alarm'] as $field => $rowKind) {
                if (isset($word['data'][$field])) {
                    $draft['data'][$field] = $this->mergeRows($rowKind, $base['data'][$field] ?? [], $draft['data'][$field] ?? [], $word['data'][$field], $path, $section, $complete, $matches, $choices);
                }
            }

            return $draft;
        }

        $draft = $this->mergeFields($base, $draft, $word, [
            'text' => 'Texte', 'code' => 'Code', 'value' => 'Valeur', 'description' => 'Description',
            'delay' => 'Délai', 'condition' => 'Condition', 'show_bullet' => 'Puce',
        ], $path, $label, $choices, $complete);
        if (isset($word['children']) || ($complete && isset($base['children']))) {
            $draft['children'] = $this->mergeRows('item', $base['children'] ?? [], $draft['children'] ?? [], $word['children'] ?? [], $path, $section, $complete, $matches, $choices);
        }

        return $draft;
    }

    private function caption(array $path, string $label): string
    {
        $parent = $this->captions[implode('/', $path)] ?? null;

        return $parent === null ? $label : $parent.' · '.$label;
    }

    private function groupLabel(int $rubric, string $group): string
    {
        return $this->rubricLabels[$rubric]['groups'][$group] ?? ($group === 'body' ? 'Contenu' : $group);
    }

    private function mergeFields(?array $base, array $draft, array $word, array $fields, array $path, string $label, array $choices, bool $complete): array
    {
        foreach ($fields as $field => $title) {
            if (! array_key_exists($field, $word) || (! $complete && blank($word[$field]))) {
                continue;
            }
            $before = $base[$field] ?? null;
            $current = $draft[$field] ?? null;
            $incoming = $word[$field];
            if ($this->equal($current, $incoming) || ($base !== null && $this->equal($before, $incoming))) {
                continue;
            }
            $conflict = ! $this->equal($before, $current);
            $operation = $incoming === null ? 'deleted' : 'modified';
            if ($this->record([...$path, $field], $label.' · '.$title, $operation, $current, $incoming, $conflict, $choices)) {
                $draft[$field] = $incoming;
            }
        }

        return $draft;
    }

    private function record(array $path, string $label, string $operation, mixed $before, mixed $after, bool $conflict, array $choices): bool
    {
        $id = hash('sha256', implode('/', $path));
        $choice = $choices[$id] ?? null;
        $this->changes[$id] = compact('id', 'label', 'operation', 'before', 'after', 'conflict', 'choice');

        return ! $conflict || $choice === 'word';
    }

    private function equal(mixed $a, mixed $b): bool
    {
        return json_encode($this->normalize($a)) === json_encode($this->normalize($b));
    }

    private function normalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value === '' ? null : $value;
        }
        unset($value['_tracking_id']);
        $first = reset($value);
        $trackedRows = is_array($first) && (isset($first['_tracking_id']) || isset($first['data']['_tracking_id']));
        if (array_is_list($value) || $trackedRows) {
            return array_map($this->normalize(...), array_values($value));
        }
        ksort($value);

        return array_map($this->normalize(...), $value);
    }

    private function byId(string $kind, array $rows): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            $indexed[$this->id($kind, $row)] = $row;
        }

        return $indexed;
    }

    private function wrapped(string $kind): bool
    {
        return $kind === 'section' || $kind === 'rubric';
    }

    private function id(string $kind, array $row): string
    {
        return $this->wrapped($kind) ? $row['data']['_tracking_id'] : $row['_tracking_id'];
    }

    private function withId(string $kind, array $row, string $id): array
    {
        if ($this->wrapped($kind)) {
            $row['data']['_tracking_id'] = $id;
        } else {
            $row['_tracking_id'] = $id;
        }

        return $row;
    }

    private function key(string $kind, array $row, string $section): string
    {
        return match ($kind) {
            'section', 'rubric' => $row['type'],
            'equipment' => EquipmentTag::key($section, $row['tag'], $row['description']) ?? $this->id($kind, $row),
            'alarm' => $row['code'] ?? $this->id($kind, $row),
            default => trim((string) ($row['text'] ?? $row['description'] ?? $row['code'] ?? '')),
        };
    }

    private function label(string $kind, array $row, string $section): string
    {
        return match ($kind) {
            'section' => $this->sectionLabels[$row['type']] ?? $row['type'],
            'equipment' => EquipmentTag::label($section, (string) $row['tag'], $row['description']) ?: 'Équipement sans tag',
            'rubric' => $this->rubricLabels[$row['data']['rubric_id']]['label'] ?? $row['type'],
            'alarm' => $row['code'] ?? 'Alarme',
            default => 'Ligne',
        };
    }
}
