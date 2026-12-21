<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Modules\ContentConfiguration\Application\AlarmDelayText;

/** Comparaison lisible, partageable avec le futur export, sans HTML en stockage. */
final class RevisionReview
{
    public function compare(array $current, array $reference): array
    {
        $before = $this->lines($reference);
        $after = $this->lines($current);
        $changes = [];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $id) {
            $old = $before[$id] ?? null;
            $new = $after[$id] ?? null;
            if ($old === $new) {
                continue;
            }
            if (($old['text'] ?? null) === ($new['text'] ?? null) && ($old['context'] ?? null) === ($new['context'] ?? null)) {
                continue;
            }
            $location = $new ?? $old;
            $changes[] = [
                'id' => $id,
                'context' => $location['context'],
                'section' => $location['section'],
                'sectionId' => $location['sectionId'],
                'equipment' => $location['equipment'],
                'equipmentId' => $location['equipmentId'],
                'scope' => $location['scope'],
                'before' => $old['text'] ?? null,
                'after' => $new['text'] ?? null,
            ];
        }

        $sectionPositions = array_flip(array_column($current['sections'] ?? [], 'id'));
        usort($changes, fn (array $left, array $right): int => ($sectionPositions[$left['sectionId']] ?? PHP_INT_MAX) <=> ($sectionPositions[$right['sectionId']] ?? PHP_INT_MAX));

        return $changes;
    }

    private function lines(array $tree): array
    {
        $rows = [];
        $walk = function (array $nodes, string $context = '', string $format = '', string $unit = '', array $parent = []) use (&$walk, &$rows): void {
            foreach ($nodes as $node) {
                if (! is_array($node) || ($node['deleted_at'] ?? null)) {
                    continue;
                }
                $title = $context;
                $location = $parent;
                if (isset($node['id'])) {
                    $text = null;
                    if (isset($node['family'])) {
                        $text = $node['label'];
                        $title = $text;
                        $location = ['section' => $text, 'sectionId' => $node['id']];
                    } elseif (isset($node['type']) && is_array($node['type'])) {
                        $text = trim(($node['tag'] ?? '').' — '.($node['description'] ?? ''));
                        $tag = $node['tag'] ?: 'Équipement';
                        $title = $context.' / '.$tag;
                        $location += ['equipment' => $tag, 'equipmentId' => $node['id'], 'equipmentContext' => $title];
                    } elseif (isset($node['definition'])) {
                        $text = $node['display_name'] ?? $node['definition']['label'];
                        $title = $context.' / '.$text;
                    } elseif (array_key_exists('text', $node)) {
                        $text = $node['text'] ?? '';
                    } elseif (isset($node['code'])) {
                        $text = $node['code'].' – '.($node['value'] ?? '');
                        if ($format === 'alarms') {
                            $text .= filled($unit) ? ' '.$unit : '';
                            $text .= app(AlarmDelayText::class)->suffix($node['delay'] ?? null, $node['condition'] ?? null);
                        } else {
                            $text .= ' - '.($node['description'] ?? '');
                            if ($format === 'timers') {
                                $text .= app(AlarmDelayText::class)->suffix($node['delay'] ?? null, $node['condition'] ?? null);
                            }
                        }
                    }
                    if ($text !== null) {
                        $equipmentContext = $location['equipmentContext'] ?? null;
                        $rows[$node['id']] = [
                            'context' => $title, 'text' => $text,
                            'section' => $location['section'] ?? null, 'sectionId' => $location['sectionId'] ?? null,
                            'equipment' => $location['equipment'] ?? null, 'equipmentId' => $location['equipmentId'] ?? null,
                            'scope' => $equipmentContext === null || $equipmentContext === $title
                                ? null
                                : substr($title, strlen($equipmentContext.' / ')),
                        ];
                    }
                }
                if (isset($node['content'],$node['definition'])) {
                    foreach ($node['definition']['groups'] as $group) {
                        $walk($node['content'][$group['key']] ?? [], $title.(filled($group['label'] ?? null) ? ' / '.$group['label'] : ''), $group['item_format'] ?? '', parent: $location);
                    }
                }
                foreach ($node as $childKey => $child) {
                    if (! is_array($child) || in_array($childKey, ['definition', 'content', 'type'], true)) {
                        continue;
                    }
                    $walk([$child], $title, $childKey === 'alarms' ? 'alarms' : $format, $node['unit'] ?? $unit, $location);
                }
            }
        };
        $walk($tree['sections'] ?? []);

        return $rows;
    }
}
