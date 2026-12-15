<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Modules\ContentConfiguration\Application\GetEquipmentConfigurations;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class PreviewFunctionalWordImport
{
    public function __construct(
        private ReadFunctionalDocx $reader,
        private GetEquipmentConfigurations $configurations,
        private WordRubricContent $content,
    ) {}

    public function handle(string $path): array
    {
        return $this->review($this->read($path));
    }

    public function read(string $path): array
    {
        return $this->reader->lines($path);
    }

    public function review(array $lines, array $corrections = [], array $rules = []): array
    {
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

        $parsed = $warnings = $sources = $targets = $contexts = [];
        $section = $equipment = $rubric = $rubricLine = $group = null;
        $sectionLevel = $equipmentLevel = null;
        foreach ($lines as $index => $line) {
            $line['source_index'] = $index;
            $sources[$index] = 'ignored';
            if (isset($corrections[$index])) {
                $sources[$index] = 'corrected';

                continue;
            }

            $text = $line['text'];
            [$label, $inline] = array_pad(explode(':', $text, 2), 2, null);
            $heading = WordRubricContent::label($text);
            $labelKey = WordRubricContent::label($label);
            if ($line['depth'] === null && isset($sectionLookup[$heading])) {
                $section = $sectionLookup[$heading];
                $sectionLevel = $line['heading'];
                $parsed[$section] ??= [];
                $equipment = $rubric = $rubricLine = $group = $equipmentLevel = null;
                $sources[$index] = 'section';

                continue;
            }

            if ($section === null) {
                $warnings[] = 'Hors d’une section reconnue « '.Str::limit($text, 140).' ».';

                continue;
            }

            $knownGroup = $rubric === null ? null : $this->rubricGroupHeading($definitions->get($rubric)->all(), $labelKey);
            $knownRubric = $definitions->has($heading) || $definitions->has($labelKey);
            $tag = $knownGroup !== null || $knownRubric ? null : $this->equipmentHeader(
                $text, $line['depth'] !== null || $line['heading'] !== null || $equipment === null,
            );
            $ruleTarget = null;
            if ($tag !== null && $rubricLine !== null) {
                $hash = hash('sha256', json_encode([$section, $rubric, $group, $line['heading'], $line['depth']], JSON_THROW_ON_ERROR));
                if (! $this->hasEquipmentEvidence($line, $lines[$index + 1] ?? null, $definitions->all())) {
                    $contexts[$index] = ['hash' => $hash, 'rubric_line' => $rubricLine];
                    $ruleGroup = $rules[$hash] ?? null;
                    $ruleTarget = $ruleGroup === null ? null : ($targets[$rubricLine.':'.$ruleGroup] ?? null);
                }
            }

            if ($ruleTarget !== null) {
                $parsed[$section][$equipment]['rubrics'][$rubric][] = [...$line, 'forced_group' => $ruleTarget['group']];
                $sources[$index] = 'learned';

                continue;
            }

            $isEquipment = $tag !== null && $line['depth'] === null
                && ($rubric === null || $this->isEquipmentInRubric($line, $equipmentLevel, $lines[$index + 1] ?? null, $definitions->all()));

            if ($isEquipment) {
                $equipment = count($parsed[$section]);
                $parsed[$section][] = ['tag' => $tag[0], 'description' => $tag[1], 'type' => null, 'rubrics' => []];
                $equipmentLevel = $line['heading'];
                $rubric = $rubricLine = $group = null;
                $sources[$index] = 'equipment';

                continue;
            }
            if ($tag === null && $knownGroup === null && ! $knownRubric && $line['heading'] !== null && $line['heading'] <= ($sectionLevel ?? 1)) {
                $warnings[] = 'Section non reconnue « '.Str::limit($text, 140).' ».';
                $section = $equipment = $rubric = $rubricLine = $group = null;

                continue;
            }
            if ($equipment === null) {
                $warnings[] = 'Sans équipement reconnu dans '.$sections[$section].' « '.Str::limit($text, 140).' ».';

                continue;
            }

            $row = &$parsed[$section][$equipment];
            if ($line['depth'] === null && $inline !== null && in_array($labelKey, ['tipo', 'type', 'tipo de equipo', 'type d equipement', 'descripcion', 'description'], true)) {
                $row[in_array($labelKey, ['descripcion', 'description'], true) ? 'description' : 'type'] = trim($inline);
                $sources[$index] = 'metadata';
            } elseif ($line['depth'] === null && $knownRubric) {
                $rubric = $definitions->has($heading) ? $heading : $labelKey;
                $rubricLine = $index;
                $row['rubrics'][$rubric] ??= [];
                $sources[$index] = 'rubric';
                $group = null;
                $matches = $definitions->get($rubric);
                if ($matches->count() === 1) {
                    $definition = $matches->first();
                    $group = count($definition['groups']) === 1 ? $definition['groups'][0]['key'] : null;
                    foreach ($definition['groups'] as $item) {
                        if ($item['item_format'] === 'alarms') {
                            continue;
                        }
                        $targets[$index.':'.$item['key']] = [
                            'label' => implode(' / ', [$sections[$section], $row['tag'], $definition['label'], $item['label'] ?? $item['key']]),
                            'section' => $section, 'equipment' => $equipment, 'rubric' => $rubric,
                            'group' => $item['key'], 'rubric_line' => $index, 'rubric_id' => $definition['id'],
                        ];
                    }
                }
                if ($inline !== null && $rubric === $labelKey && trim($inline) !== '') {
                    $row['rubrics'][$rubric][] = [...$line, 'text' => trim($inline)];
                }
            } elseif ($rubric !== null && ($line['heading'] === null || $knownGroup !== null || $tag !== null)) {
                $row['rubrics'][$rubric][] = $line;
                if ($knownGroup !== null && $line['depth'] === null) {
                    $group = $knownGroup['key'] ?? $group;
                    if ($knownGroup !== [] && trim($inline ?? '') === '') {
                        $sources[$index] = 'group';
                    }
                }
                if ($sources[$index] !== 'group') {
                    $sources[$index] = $tag !== null && $line['depth'] === null ? 'ambiguous' : 'content';
                }
                if ($sources[$index] === 'ambiguous') {
                    $warnings[] = 'Ligne avec un tag conservée dans la rubrique « '.Str::limit($text, 140).' ».';
                }
            } elseif ($line['heading'] === null && $line['depth'] === null) {
                $row['description'] = trim($row['description']."\n".$text);
                $sources[$index] = 'description';
            } else {
                $warnings[] = 'Rubrique non reconnue pour '.$row['tag'].' « '.Str::limit($text, 140).' ».';
                $rubric = $rubricLine = $group = null;
            }
            unset($row);
        }

        $targets = array_filter($targets, function (array $target) use ($catalogue, $parsed, $rubricCatalogue): bool {
            $row = $parsed[$target['section']][$target['equipment']];
            $type = $this->equipmentType($row, $catalogue->get($target['section'], collect())->all());
            if ($type === null) {
                return $rubricCatalogue->firstWhere('id', $target['rubric_id'])->allowsSection($target['section']);
            }

            return in_array($target['rubric_id'], array_column($type['rubrics'], 'id'), true);
        });

        foreach ($corrections as $index => $targetKey) {
            $target = $targets[$targetKey] ?? null;
            if ($target === null || ! isset($lines[$index])) {
                throw new InvalidArgumentException('La rubrique de destination est introuvable. Choisissez une autre destination.');
            }
            $parsed[$target['section']][$target['equipment']]['rubrics'][$target['rubric']][] = [
                ...$lines[$index], 'source_index' => $index, 'forced_group' => $target['group'],
            ];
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
                foreach ($row['rubrics'] as &$rubricLines) {
                    usort($rubricLines, fn (array $a, array $b): int => $a['source_index'] <=> $b['source_index']);
                }
                unset($rubricLines);
                $equipments[] = $this->equipment($row, $catalogue->get($code, collect())->all(), $eligible, $positions, $warnings);
            }
            $state['sections'][] = [
                'type' => $code, 'data' => ['_tracking_id' => (string) Str::uuid(), 'equipments' => $equipments],
            ];
        }
        if ($state['sections'] === []) {
            array_unshift($warnings, 'Aucune section du catalogue n’a été reconnue.');
        }

        return compact('state', 'warnings', 'sources', 'targets', 'contexts');
    }

    private function rubricGroupHeading(array $definitions, string $heading): ?array
    {
        if (in_array($heading, ['and', 'or', 'y', 'o'], true)) {
            return [];
        }

        foreach ($definitions as $definition) {
            $group = WordRubricContent::groupHeadings($definition['groups'])[$heading] ?? null;
            if ($group !== null) {
                return $group;
            }
        }

        return null;
    }

    private function isEquipmentInRubric(array $line, ?int $equipmentLevel, ?array $next, array $definitions): bool
    {
        return ($line['heading'] !== null && $equipmentLevel !== null && $line['heading'] <= $equipmentLevel)
            || $this->hasEquipmentEvidence($line, $next, $definitions);
    }

    private function hasEquipmentEvidence(array $line, ?array $next, array $definitions): bool
    {
        $hint = WordRubricContent::label(Str::before($next['text'] ?? '', ':'));

        return preg_match('/^(tag|etiqueta|rep[eè]re)\s*:/iu', $line['text']) === 1
            || (($next['depth'] ?? null) === null && (isset($definitions[$hint]) || in_array($hint, ['tipo', 'type', 'tipo de equipo', 'type d equipement'], true)));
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

    private function equipmentType(array $row, array $types): ?array
    {
        $hint = WordRubricContent::label($row['type'] ?? '');
        $candidates = collect($types)->filter(fn (array $type): bool => $hint !== ''
            ? in_array($hint, [WordRubricContent::label($type['label']), WordRubricContent::label($type['code'])], true)
            : array_diff(array_keys($row['rubrics']), array_map(fn (array $rubric): string => WordRubricContent::label($rubric['label']), $type['rubrics'])) === []);

        return $candidates->count() === 1 ? $candidates->first() : null;
    }

    private function equipment(array $row, array $types, array $definitions, array $positions, array &$warnings): array
    {
        $type = $this->equipmentType($row, $types);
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
