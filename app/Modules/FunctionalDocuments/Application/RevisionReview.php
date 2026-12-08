<?php

namespace App\Modules\FunctionalDocuments\Application;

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
            $changes[] = ['id' => $id, 'context' => $new['context'] ?? $old['context'], 'before' => $old['text'] ?? null, 'after' => $new['text'] ?? null];
        }

        return $changes;
    }

    private function lines(array $tree): array
    {
        $rows = [];
        $walk = function (array $nodes, string $context = '', string $format = '', string $unit = '') use (&$walk, &$rows): void {
            foreach ($nodes as $key => $node) {
                if (! is_array($node) || ($node['deleted_at'] ?? null)) {
                    continue;
                }
                $title = $context;
                if (isset($node['id'])) {
                    $text = null;
                    if (isset($node['family'])) {
                        $text = $node['label'];
                        $title = $text;
                    } elseif (isset($node['type']) && is_array($node['type'])) {
                        $text = trim(($node['tag'] ?? '').' — '.($node['description'] ?? ''));
                        $title = $context.' / '.($node['tag'] ?: 'Équipement');
                    } elseif (isset($node['definition'])) {
                        $text = $node['definition']['label'];
                        $title = $context.' / '.$text;
                    } elseif (array_key_exists('text', $node)) {
                        $text = $node['text'] ?? '';
                    } elseif (isset($node['code'])) {
                        $text = $node['code'].' – '.($node['value'] ?? '');
                        if ($format === 'alarms') {
                            $text .= filled($unit) ? ' '.$unit : '';
                            if (filled($node['delay'] ?? null)) {
                                $text .= ', activada despues de '.$node['delay'].' s.';
                            }
                        } else {
                            $text .= ' - '.($node['description'] ?? '');
                        }
                    }
                    if ($text !== null) {
                        $rows[$node['id']] = ['context' => $title, 'text' => $text];
                    }
                }
                if (isset($node['content'],$node['definition'])) {
                    foreach ($node['definition']['groups'] as $group) {
                        $walk($node['content'][$group['key']] ?? [], $title.(filled($group['label'] ?? null) ? ' / '.$group['label'] : ''), $group['item_format'] ?? '');
                    }
                }
                foreach ($node as $childKey => $child) {
                    if (! is_array($child) || in_array($childKey, ['definition', 'content', 'type'], true)) {
                        continue;
                    }
                    $walk([$child], $title, $childKey === 'alarms' ? 'alarms' : $format, $node['unit'] ?? $unit);
                }
            }
        };
        $walk($tree['sections'] ?? []);

        return $rows;
    }
}
