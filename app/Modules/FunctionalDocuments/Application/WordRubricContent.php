<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Modules\ContentConfiguration\Application\AlarmDelayText;
use App\Modules\ContentConfiguration\Domain\BlockType;
use Illuminate\Support\Str;

/** Produit les blocs attendus par le formulaire à partir des groupes reconnus. */
final class WordRubricContent
{
    private const STRUCTURED_ITEM = '/^\s*[•◦▪]?\s*(?:(?<code>[PT]\d+)\s*[-–—:]\s*)?(?<value>.+?)\s+[-–—:]\s+(?<description>.+)$/ui';

    private const ALARM_ITEM = '/^\s*[•◦▪]?\s*(AH|AL|WH|WL)\s*[-–—:=]?\s*(-?\d+(?:[.,]\d+)?)\s*(.*)$/ui';

    private const ALARM_UNIT = '/^(?:unidad|unit[eé]|unit)\s*:\s*(.+)$/ui';

    public function __construct(private AlarmDelayText $timers) {}

    public function review(array $groups, array $lines, array $corrections): array
    {
        $matches = self::groupHeadings($groups);
        $aliases = $this->groupAliases($matches);
        $definitions = array_column($groups, null, 'key');
        $content = $targets = $sources = $warnings = [];
        $optionLabels = null;

        $formats = array_column($groups, 'item_format');
        foreach ($this->splitBlocks($lines, $matches, $aliases, $sources) as $block) {
            $index = $block['lines'][0]['index'];
            $nested = max(array_column($block['lines'], 'depth')) > 0;
            $format = $nested ? null : $this->structuredFormat($block['lines'], $formats);
            $namedGroup = $block['group'];
            $compatible = array_filter($definitions, function (array $group) use ($block, $nested, $format, $namedGroup): bool {
                $type = $group['allowed_blocks'][0];

                if ($block['kind'] === 'paragraph') {
                    return $type === 'paragraph' || ($format !== null && $group['item_format'] === $format)
                        || ($group['key'] === $namedGroup && $group['item_format'] === 'text');
                }

                return $nested ? $type === 'nested_list' : in_array($type, ['nested_list', 'bullet_list'], true);
            });
            $structured = $format === null ? [] : array_filter($compatible, fn (array $group): bool => $group['item_format'] === $format);
            $automatic = $namedGroup !== null ? (isset($compatible[$namedGroup]) ? $namedGroup : null)
                : (count($structured) === 1 ? array_key_first($structured) : (count($compatible) === 1 ? array_key_first($compatible) : null));
            if ($compatible === [] && $block['kind'] === 'paragraph' && array_intersect($formats, ['alarms', 'timers']) !== []) {
                $compatible = array_filter($definitions, fn (array $group): bool => $group['item_format'] === 'text'
                    && in_array($group['allowed_blocks'][0], ['bullet_list', 'nested_list'], true));
            }
            $key = $corrections[$index] ?? $automatic;
            if ($key !== null && ! isset($compatible[$key])) {
                throw new \InvalidArgumentException('Le groupe ne correspond pas au type du bloc Word.');
            }
            if ($automatic === null || isset($corrections[$index])) {
                $optionLabels ??= $this->groupOptionLabels($definitions);
                $targets[$index] = [
                    'options' => array_intersect_key($optionLabels, $compatible),
                    'title' => $block['title'],
                ];
            }
            foreach ($block['lines'] as $line) {
                $sources[$line['index']] = $key === null ? 'ambiguous' : (isset($corrections[$index]) ? 'corrected' : 'content');
            }
            if ($key === null) {
                $warnings[] = 'Bloc sans groupe compatible identifié « '.Str::limit($block['lines'][0]['text'], 140).' ».';

                continue;
            }

            $content[$key] = [...($content[$key] ?? []), ...$block['lines']];
        }

        $blocks = [];
        foreach ($content as $key => $rows) {
            $group = $definitions[$key];
            $blocks[$key] = [[
                'type' => $group['allowed_blocks'][0],
                'data' => ['_tracking_id' => (string) Str::uuid(), ...$this->block($group, $rows, $warnings)],
            ]];
        }

        return ['content' => $blocks, 'targets' => $targets, 'sources' => $sources, 'warnings' => $warnings];
    }

    private function groupOptionLabels(array $groups): array
    {
        $labels = [];
        foreach ($groups as $key => $group) {
            $type = BlockType::tryFrom($group['allowed_blocks'][0]);
            $format = __(match ($group['item_format']) {
                'alarms' => 'Alarmas',
                'parameters' => 'Parámetros',
                'timers' => 'Timers',
                default => $type === BlockType::BulletList ? 'Liste libre' : ($type?->label() ?? 'Groupe de contenu'),
            });
            $title = trim($group['label'] ?? '');
            $labels[$key] = $title === '' || self::label($title) === self::label($format)
                ? $format
                : $title.' · '.$format;
        }

        $counts = array_count_values($labels);
        $positions = [];
        foreach ($labels as $key => $label) {
            if ($counts[$label] > 1) {
                $positions[$label] = ($positions[$label] ?? 0) + 1;
                $labels[$key] = $label.' ('.$positions[$label].')';
            }
        }

        return $labels;
    }

    private function structuredFormat(array $lines, array $formats): ?string
    {
        if (in_array('alarms', $formats, true)) {
            $thresholds = array_filter($lines, fn (array $line): bool => ! preg_match(self::ALARM_UNIT, $line['text']));
            if ($thresholds !== [] && array_all($thresholds, fn (array $line): bool => preg_match(self::ALARM_ITEM, $line['text']) === 1)) {
                return 'alarms';
            }
        }

        return in_array('timers', $formats, true) && array_all($lines, $this->isTimerLine(...)) ? 'timers' : null;
    }

    private function isTimerLine(array $line): bool
    {
        [$text] = $this->timers->splitSuffix($line['text']);
        if (! preg_match(self::STRUCTURED_ITEM, $text, $parts)) {
            return false;
        }

        $code = strtoupper($parts['code']);

        return str_starts_with($code, 'T') || ($code === '' && preg_match(
            '/^\d+(?:[.,]\d+)?\h*(?:ms|s|sec|seg|min|h|segundos?|secondes?|seconds?|minutes?|minutos?|heures?|horas?|hours?)\.?$/iuD',
            trim($parts['value']),
        ) === 1);
    }

    private function splitBlocks(array $lines, array $matches, array $aliases, array &$sources): array
    {
        $blocks = [];
        $title = $group = $previousList = $current = null;
        foreach ($lines as $line) {
            $label = self::label($line['text']);
            if ($line['heading'] !== null || ($line['kind'] === 'paragraph' && isset($matches[$label]))) {
                $title = $label;
                $group = $matches[$label]['key'] ?? ($line['heading'] === 4 ? ($aliases[$this->groupAlias($label)] ?? null) : null);
                $current = null;
                $sources[$line['index']] = 'group';

                continue;
            }

            $kind = $line['kind'] === 'paragraph' ? 'paragraph' : 'list';
            $newList = $kind === 'list' && $line['list'] !== null && $previousList !== null
                && $line['list'] !== $previousList && ($line['depth'] ?? 0) === 0;
            if ($current === null || $blocks[$current]['kind'] !== $kind || $newList) {
                $current = count($blocks);
                $blocks[] = ['kind' => $kind, 'title' => $title, 'group' => $group, 'lines' => []];
            }
            $blocks[$current]['lines'][] = $line;
            $previousList = $line['list'];
        }

        return $blocks;
    }

    private function groupAliases(array $matches): array
    {
        $aliases = [];
        foreach ($matches as $label => $group) {
            $aliases[$this->groupAlias((string) $label)][$group['key']] = true;
        }

        return array_map(array_key_first(...), array_filter($aliases, fn (array $groups): bool => count($groups) === 1));
    }

    private function groupAlias(string $label): string
    {
        return implode(' ', array_diff(explode(' ', $label), ['de', 'del']));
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
                if ($group['item_format'] === 'timers') {
                    [$text, $delay, $condition] = $this->timers->splitSuffix($text);
                    $item += array_filter(['delay' => $delay, 'condition' => $condition], fn (mixed $value): bool => $value !== null);
                }
                if (preg_match(self::STRUCTURED_ITEM, $text, $parts)) {
                    $item += ['value' => $parts['value'], 'description' => $parts['description']];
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
            if (preg_match(self::ALARM_UNIT, $text, $matches)) {
                $unit ??= $matches[1];

                continue;
            }
            if (! preg_match(self::ALARM_ITEM, $text, $parts)) {
                $warnings[] = 'Alarme non reconnue « '.Str::limit($text, 140).' ».';

                continue;
            }
            [$suffix, $delay, $condition] = $this->timers->splitSuffix(trim($parts[3], ' ,;'));
            $delay ??= preg_match('/\b(\d+(?:[.,]\d+)?)\s*(?:s|seg(?:undos?)?|secondes?)\b/ui', $suffix, $seconds)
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
                ...($condition === null ? [] : ['condition' => $condition]),
            ];
        }

        return ['unit' => $unit, 'alarms' => array_values($alarms)];
    }
}
