<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Modules\ContentConfiguration\Application\GetEquipmentConfigurations;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use Illuminate\Support\Str;

final class PreviewFunctionalWordImport
{
    public function __construct(
        private ReadFunctionalDocx $reader,
        private GetEquipmentConfigurations $configurations,
        private WordRubricContent $content,
    ) {}

    /** @return array{state: array{sections: array}, warnings: list<string>} */
    public function handle(string $path): array
    {
        $lines = $this->reader->lines($path);
        $sections = DocumentSectionType::options();
        $sectionLookup = [];
        foreach ($sections as $code => $label) {
            $sectionLookup[WordRubricContent::label($code)] = $code;
            $sectionLookup[WordRubricContent::label($label)] = $code;
        }
        foreach ([
            'valve' => ['valvulas', 'valvula', 'vannes'],
            'motor' => ['motores', 'motor'],
            'pid' => ['controladores', 'controllers'],
            'indicator' => ['indicadores', 'indicators'],
        ] as $code => $aliases) {
            if (isset($sections[$code])) {
                foreach ($aliases as $alias) {
                    $sectionLookup[$alias] ??= $code;
                }
            }
        }
        $catalogue = collect($this->configurations->all())->groupBy('section_code');
        $rubricCatalogue = Rubric::query()->with('sections')->inCatalogueOrder()->get();
        $compiled = $rubricCatalogue->mapWithKeys(fn (Rubric $rubric): array => [$rubric->id => $rubric->compiledDefinition()->toArray()]);
        $definitions = $compiled->groupBy(fn (array $rubric): string => WordRubricContent::label($rubric['label']));

        $parsed = [];
        $warnings = [];
        $section = $equipment = $rubric = null;
        $sectionLevel = null;
        foreach ($lines as $line) {
            $text = $line['text'];
            [$label, $inline] = array_pad(explode(':', $text, 2), 2, null);
            $heading = WordRubricContent::label($text);
            $labelKey = WordRubricContent::label($label);
            if ($line['depth'] === null && isset($sectionLookup[$heading])) {
                $section = $sectionLookup[$heading];
                $sectionLevel = $line['heading'];
                $parsed[$section] ??= [];
                $equipment = $rubric = null;

                continue;
            }

            if ($section === null) {
                $warnings[] = 'Hors d’une section reconnue « '.Str::limit($text, 140).' ».';

                continue;
            }
            $tag = $line['depth'] === null ? $this->equipmentHeader($text, $line['heading'] !== null || $equipment === null) : null;
            $knownGroup = $rubric !== null && $this->isRubricGroupHeading($definitions->get($rubric)->all(), $labelKey);
            $knownRubric = $definitions->has($heading) || $definitions->has($labelKey);
            if ($tag === null && ! $knownGroup && ! $knownRubric && $line['heading'] !== null && $line['heading'] <= ($sectionLevel ?? 1)) {
                $warnings[] = 'Section non reconnue « '.Str::limit($text, 140).' ».';
                $section = $equipment = $rubric = null;

                continue;
            }
            if ($tag !== null) {
                $equipment = count($parsed[$section]);
                $parsed[$section][] = ['tag' => $tag[0], 'description' => $tag[1], 'type' => null, 'rubrics' => []];
                $rubric = null;

                continue;
            }
            if ($equipment === null) {
                $warnings[] = 'Sans équipement reconnu dans '.$sections[$section].' « '.Str::limit($text, 140).' ».';

                continue;
            }
            $row = &$parsed[$section][$equipment];
            if ($line['depth'] === null && $inline !== null && in_array($labelKey, ['tipo', 'type', 'tipo de equipo', 'type d equipement', 'descripcion', 'description'], true)) {
                $row[in_array($labelKey, ['descripcion', 'description'], true) ? 'description' : 'type'] = trim($inline);
            } elseif ($line['depth'] === null && $knownRubric) {
                $rubric = $definitions->has($heading) ? $heading : $labelKey;
                $row['rubrics'][$rubric] ??= [];
                if ($inline !== null && $rubric === $labelKey && trim($inline) !== '') {
                    $row['rubrics'][$rubric][] = [...$line, 'text' => trim($inline)];
                }
            } elseif ($rubric !== null && ($line['heading'] === null || $knownGroup)) {
                $row['rubrics'][$rubric][] = $line;
            } elseif ($line['heading'] === null && $line['depth'] === null) {
                $row['description'] = trim($row['description']."\n".$text);
            } else {
                $warnings[] = 'Rubrique non reconnue pour '.$row['tag'].' « '.Str::limit($text, 140).' ».';
                $rubric = null;
            }
            unset($row);
        }

        $state = ['sections' => []];
        $positions = array_flip($compiled->keys()->all());
        $tags = [];
        foreach ($parsed as $code => $rows) {
            $equipments = [];
            $eligible = $rubricCatalogue->filter(fn (Rubric $rubric): bool => $rubric->allowsSection($code))
                ->map(fn (Rubric $rubric): array => $compiled[$rubric->id])
                ->groupBy(fn (array $rubric): string => WordRubricContent::label($rubric['label']))->all();
            foreach ($rows as $row) {
                $tag = mb_strtolower($row['tag']);
                if (isset($tags[$tag])) {
                    $warnings[] = 'Tag en double « '.$row['tag'].' ».';
                }
                $tags[$tag] = true;
                $equipments[] = $this->equipment($row, $catalogue->get($code, collect())->all(), $eligible, $positions, $warnings);
            }
            $state['sections'][] = [
                'type' => $code, 'data' => ['_tracking_id' => (string) Str::uuid(), 'equipments' => $equipments],
            ];
        }
        if ($state['sections'] === []) {
            array_unshift($warnings, 'Aucune section du catalogue n’a été reconnue.');
        }

        return ['state' => $state, 'warnings' => $warnings];
    }

    private function isRubricGroupHeading(array $definitions, string $heading): bool
    {
        if (in_array($heading, ['and', 'or', 'y', 'o'], true)) {
            return true;
        }

        foreach ($definitions as $definition) {
            if (isset(WordRubricContent::groupHeadings($definition['groups'])[$heading])) {
                return true;
            }
        }

        return false;
    }

    /** Un tag industriel contient des lettres et des chiffres, ou est indiqué par « Tag ». */
    private function equipmentHeader(string $text, bool $allowPlainDescription): ?array
    {
        if (preg_match('/^(?:tag|etiqueta|rep[eè]re)\s*:\s*(\S+)(?:\s*[-–—:]\s+(.+)|\s+(.+))?$/ui', $text, $parts)) {
            return [$parts[1], trim(($parts[2] ?? '') ?: ($parts[3] ?? ''))];
        }
        $pattern = $allowPlainDescription
            ? '/^([\pL\d][\pL\d_.\/-]*)(?:(?:\s*:\s*|\s+[-–—|]\s+|\s+)(.+))?$/u'
            : '/^([\pL\d][\pL\d_.\/-]*)(?:\s+[-–—|]\s+(.+)|:\s*(.+))?$/u';
        if (! preg_match($pattern, $text, $parts)
            || ! preg_match('/\pL/u', $parts[1]) || ! preg_match('/\d/', $parts[1])
            || (! $allowPlainDescription && preg_match('/^[PT]\d+$/i', $parts[1]))) {
            return null;
        }

        return [$parts[1], trim(($parts[2] ?? '') ?: ($parts[3] ?? ''))];
    }

    private function equipment(array $row, array $types, array $definitions, array $positions, array &$warnings): array
    {
        $hint = WordRubricContent::label($row['type'] ?? '');
        $candidates = collect($types)->filter(fn (array $type): bool => $hint !== ''
            ? in_array($hint, [WordRubricContent::label($type['label']), WordRubricContent::label($type['code'])], true)
            : array_diff(array_keys($row['rubrics']), array_map(fn (array $rubric): string => WordRubricContent::label($rubric['label']), $type['rubrics'])) === []);
        $type = $candidates->count() === 1 ? $candidates->first() : null;
        if ($type === null) {
            $warnings[] = 'Type d’équipement à confirmer pour '.$row['tag'].($row['type'] ? ' (« '.$row['type'].' »)' : '').'.';
        }
        $allowed = $type === null ? $definitions : collect($type['rubrics'])
            ->groupBy(fn (array $rubric): string => WordRubricContent::label($rubric['label']))->all();
        $rubrics = [];
        foreach (array_diff_key($row['rubrics'], $allowed) as $label => $lines) {
            $warnings[] = 'Rubrique « '.$label.' » non disponible pour '.$row['tag'].'.';
            foreach ($lines as $line) {
                $warnings[] = Str::limit($line['text'], 140);
            }
        }
        foreach (array_intersect_key($allowed, $row['rubrics']) as $label => $matches) {
            $lines = $row['rubrics'][$label];
            if (count($matches) !== 1) {
                $warnings[] = 'Rubrique « '.$label.' » à confirmer pour '.$row['tag'].'.';
                foreach ($lines as $line) {
                    $warnings[] = Str::limit($line['text'], 140);
                }

                continue;
            }
            $definition = collect($matches)->first();
            $id = $definition['id'];
            $rubrics[] = ['type' => 'rubric_'.$id, 'data' => [
                '_tracking_id' => (string) Str::uuid(), 'rubric_id' => $id,
                'content' => $this->content->build($definition['groups'], $lines, $warnings),
            ]];
        }

        usort($rubrics, fn (array $left, array $right): int => $positions[$left['data']['rubric_id']] <=> $positions[$right['data']['rubric_id']]);

        return [
            '_tracking_id' => (string) Str::uuid(), 'equipment_type_id' => $type['id'] ?? null,
            'tag' => $row['tag'], 'description' => $row['description'] ?: null, 'rubrics' => $rubrics,
        ];
    }
}
