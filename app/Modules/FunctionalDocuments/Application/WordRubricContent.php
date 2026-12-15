<?php

namespace App\Modules\FunctionalDocuments\Application;

use Illuminate\Support\Str;

/** Produit les blocs attendus par le formulaire à partir des groupes reconnus. */
final class WordRubricContent
{
    public function build(array $groups, array $lines, array &$warnings): array
    {
        $content = [];
        $group = count($groups) === 1 ? $groups[0] : null;
        $matches = self::groupHeadings($groups);

        foreach ($lines as $line) {
            if (isset($line['forced_group'])) {
                $content[$line['forced_group']][] = $line;

                continue;
            }
            [$label, $inline] = array_pad(explode(':', $line['text'], 2), 2, null);
            $key = self::label($label);
            $heading = $matches[$key] ?? $matches[preg_replace('/\s+(and|or)$/', '', $key)] ?? null;
            if ($heading && $line['depth'] === null) {
                $group = $heading;
                if ($inline !== null && trim($inline) !== '') {
                    $content[$group['key']][] = [...$line, 'text' => trim($inline)];
                }

                continue;
            }
            if ($group === null) {
                $warnings[] = 'Groupe non reconnu pour « '.Str::limit($line['text'], 140).' ».';

                continue;
            }
            $content[$group['key']][] = $line;
        }

        $blocks = [];
        foreach ($groups as $definition) {
            $key = $definition['key'];
            if (isset($content[$key])) {
                $type = $definition['allowed_blocks'][0];
                $blocks[$key] = [[
                    'type' => $type,
                    'data' => ['_tracking_id' => (string) Str::uuid(), ...$this->block($definition, $content[$key], $warnings)],
                ]];
            }
        }

        return $blocks;
    }

    public static function groupHeadings(array $groups): array
    {
        $matches = [];
        foreach ($groups as $definition) {
            foreach (array_filter([$definition['key'], $definition['label'] ?? null]) as $label) {
                $key = self::label($label);
                $matches[$key] = $definition;
                $matches[preg_replace('/\s+(and|or)$/', '', $key)] ??= $definition;
            }
        }

        return $matches;
    }

    public static function label(string $text): string
    {
        $text = preg_replace('/^\s*\d+(?:\.\d+)*(?:[.)\-]\s*|\s+)/', '', $text);

        return Str::of($text)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim()->toString();
    }

    private function block(array $group, array $lines, array &$warnings): array
    {
        if ($group['allowed_blocks'][0] === 'paragraph') {
            return ['text' => implode("\n", array_column($lines, 'text'))];
        }
        if ($group['item_format'] === 'alarms') {
            return $this->alarms($lines, $warnings);
        }

        $nested = $group['allowed_blocks'][0] === 'nested_list';
        $items = [];
        foreach ($lines as $line) {
            $text = $line['text'];
            $item = ['_tracking_id' => (string) Str::uuid()];
            if (in_array($group['item_format'], ['parameters', 'timers'], true)) {
                if (preg_match('/^(?:[PT]\d+\s*[-–—:]\s*)?(.+?)\s+[-–—:]\s+(.+)$/ui', $text, $parts)) {
                    $item += ['value' => $parts[1], 'description' => $parts[2]];
                } else {
                    $item += ['value' => null, 'description' => $text];
                    $warnings[] = 'Valeur à compléter pour « '.Str::limit($text, 140).' ».';
                }
            } else {
                $item['text'] = preg_replace('/^\s*[•◦▪]\s*/u', '', $text);
            }

            if ($nested) {
                $item['show_bullet'] = $line['depth'] !== null || preg_match('/^\s*[•◦▪]/u', $text) === 1;
                $this->appendNested($items, min($line['depth'] ?? 0, $group['max_depth'] - 1), $item);
            } else {
                $items[] = $item;
            }
        }

        return ['items' => $items];
    }

    private function appendNested(array &$items, int $depth, array $item): void
    {
        if ($depth <= 0 || $items === []) {
            $items[] = $item;

            return;
        }
        $last = array_key_last($items);
        $items[$last]['children'] ??= [];
        $this->appendNested($items[$last]['children'], $depth - 1, $item);
    }

    private function alarms(array $lines, array &$warnings): array
    {
        $unit = null;
        $alarms = [];
        foreach ($lines as $line) {
            $text = $line['text'];
            if (preg_match('/^(?:unidad|unit[eé]|unit)\s*:\s*(.+)$/ui', $text, $matches)) {
                $unit ??= $matches[1];

                continue;
            }
            if (! preg_match('/^\s*[•◦▪]?\s*(AH|AL|WH|WL)\s*[-–—:=]?\s*(-?\d+(?:[.,]\d+)?)\s*(.*)$/ui', $text, $parts)) {
                $warnings[] = 'Alarme non reconnue « '.Str::limit($text, 140).' ».';

                continue;
            }
            $suffix = trim($parts[3], ' ,;');
            $delay = preg_match('/\b(\d+(?:[.,]\d+)?)\s*(?:s|seg(?:undos?)?|secondes?)\b/ui', $suffix, $seconds)
                ? (float) str_replace(',', '.', $seconds[1])
                : null;
            $possibleUnit = trim(preg_split('/[,;]|\b(?:activad[ao]|despu[eé]s|retard|delai|delay)\b|\d/ui', $suffix)[0] ?? '');
            $possibleUnit = preg_replace('/^[\h—–-]+|[\h—–-]+$/u', '', $possibleUnit);
            if ($possibleUnit !== '' && $unit !== null && $unit !== $possibleUnit) {
                $warnings[] = 'Unité différente pour « '.Str::limit($text, 140).' ».';
            }
            $unit ??= $possibleUnit !== '' ? $possibleUnit : null;
            $code = strtoupper($parts[1]);
            if (isset($alarms[$code])) {
                $warnings[] = 'Code d’alarme en double « '.Str::limit($text, 140).' ».';

                continue;
            }
            $alarms[$code] = [
                '_tracking_id' => (string) Str::uuid(),
                'code' => $code, 'value' => (float) str_replace(',', '.', $parts[2]),
                'delay_enabled' => $delay !== null, 'delay' => $delay,
            ];
        }

        return ['unit' => $unit, 'alarms' => array_values($alarms)];
    }
}
