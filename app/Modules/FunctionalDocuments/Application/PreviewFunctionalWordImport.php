<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Modules\ContentConfiguration\Application\GetEquipmentConfigurations;
use App\Modules\ContentConfiguration\Domain\EquipmentText;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\FunctionalDocuments\Domain\EquipmentTag;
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

    public function review(array $lines, array $corrections = [], array $aliases = [], array $defaultTypeCodes = []): array
    {
        $sections = DocumentSectionType::options();
        [$parsed, $sources, $warnings, $deletionProtection] = $this->structure($lines, $sections);
        $catalogue = collect($this->configurations->all())->groupBy('section_code');
        $rubrics = Rubric::query()->with('sections')->inCatalogueOrder()->get();
        $compiled = $rubrics->mapWithKeys(fn (Rubric $rubric): array => [$rubric->id => $rubric->compiledDefinition()->toArray()]);
        $positions = array_flip($compiled->keys()->all());
        $state = ['sections' => []];
        $targets = $tags = $observedAliases = [];

        foreach ($parsed as $code => $rows) {
            $warningOffset = count($warnings);
            if ($rows === []) {
                $deletionProtection['sections'][$code] = true;
            }
            $eligible = $rubrics->filter(fn (Rubric $rubric): bool => $rubric->allowsSection($code))
                ->mapWithKeys(fn (Rubric $rubric): array => [$rubric->id => $compiled[$rubric->id]])->all();
            $types = $catalogue->get($code, collect())->all();
            $defaultType = $this->defaultEquipmentType($types, $defaultTypeCodes[$code] ?? []);
            $equipments = [];
            foreach ($rows as $row) {
                foreach ($row['rubrics'] as $rubric) {
                    $hash = hash('sha256', WordRubricContent::label($rubric['title']));
                    if (isset($aliases[$code][$hash])) {
                        $observedAliases[$code][$hash] = $rubric['title'];
                    }
                }
                $key = EquipmentTag::key($code, $row['tag'], $row['description']);
                if ($key !== null) {
                    if (isset($tags[$key])) {
                        $deletionProtection['sections'][$tags[$key]] = true;
                        $warnings[] = 'Tag en double « '.EquipmentTag::label($code, $row['tag'], $row['description']).' ».';
                    }
                    $tags[$key] = $code;
                }
                $equipments[] = $this->equipment(
                    $row, $code, $sections[$code], $types, $defaultType, $eligible, $positions,
                    $corrections, $aliases[$code] ?? [], $targets, $sources, $warnings,
                );
            }
            foreach (array_slice($warnings, $warningOffset) as $warning) {
                if (! str_ends_with($warning, '— Type d’équipement à confirmer.')) {
                    $deletionProtection['sections'][$code] = true;
                    break;
                }
            }
            $state['sections'][] = ['type' => $code, 'data' => [
                '_tracking_id' => (string) Str::uuid(), 'equipments' => $equipments,
            ]];
        }
        if ($state['sections'] === []) {
            array_unshift($warnings, 'Aucune section du catalogue n’a été reconnue en Heading 01.');
        }

        $state['sections'] = array_values(DocumentSectionType::orderRows($state['sections'], 'type', $sections));

        return compact('state', 'warnings', 'sources', 'targets', 'deletionProtection', 'observedAliases');
    }

    private function structure(array $lines, array $sections): array
    {
        $lookup = [];
        foreach ([
            'valve' => ['valvulas', 'valvula', 'vannes'], 'motor' => ['motores'],
            'pid' => ['controladores', 'controllers'], 'indicator' => ['indicadores', 'indicators'],
        ] as $code => $aliases) {
            if (isset($sections[$code])) {
                foreach ($aliases as $alias) {
                    $lookup[$alias] = $code;
                }
            }
        }
        foreach ($sections as $code => $label) {
            $lookup[WordRubricContent::label($code)] = $code;
            $lookup[WordRubricContent::label($label)] = $code;
        }

        $parsed = $sources = $warnings = [];
        $deletionProtection = ['sections' => [], 'absent' => false];
        $section = $equipment = $rubric = null;
        foreach ($lines as $index => $line) {
            $sources[$index] = 'ignored';
            if ($line['heading'] === 1) {
                $section = $lookup[WordRubricContent::label($line['text'])] ?? null;
                $equipment = $rubric = null;
                if ($section === null) {
                    $deletionProtection['absent'] = true;
                    $warnings[] = 'Section non reconnue « '.$line['text'].' ».';
                } else {
                    $parsed[$section] ??= [];
                    $sources[$index] = 'section';
                }

                continue;
            }
            if ($section === null) {
                continue;
            }
            if ($line['heading'] === 2 && $line['text'] === '') {
                $equipment = $rubric = null;
                $warnings[] = $sections[$section].' — Heading 02 sans tag.';
                $deletionProtection['sections'][$section] = true;

                continue;
            }
            if ($line['heading'] === 2) {
                [$tag, $description] = array_pad(preg_split('/\s+/u', $line['text'], 2), 2, null);
                if (preg_match('/^([a-z]+)\h*[:–—]\h*(.*)$/isuD', $line['text'], $heading)
                    && EquipmentTag::usesDescription($section, $heading[1])) {
                    [, $tag, $description] = $heading;
                }
                $equipment = count($parsed[$section]);
                $parsed[$section][] = [
                    'tag' => $tag, 'description' => preg_replace('/^[-–—]\h*/u', '', $description ?? ''),
                    'hint' => null, 'direct_text' => [], 'rubrics' => [],
                ];
                $rubric = null;
                $beforeRubrics = true;
                $sources[$index] = 'equipment';

                continue;
            }
            if ($equipment === null) {
                if ($line['heading'] === 3) {
                    $deletionProtection['sections'][$section] = true;
                    $warnings[] = $sections[$section].' — rubrique sans Heading 02 « '.$line['text'].' ».';
                }

                continue;
            }

            $row = &$parsed[$section][$equipment];
            if ($line['heading'] === 3) {
                $beforeRubrics = false;
            }
            if ($line['heading'] === 3 && $line['text'] === '') {
                $rubric = null;
                $deletionProtection['sections'][$section] = true;
            } elseif ($line['heading'] === 3) {
                $rubric = $index;
                $row['rubrics'][$rubric] = ['title' => $line['text'], 'lines' => []];
                $sources[$index] = 'rubric';
            } elseif ($rubric !== null) {
                $row['rubrics'][$rubric]['lines'][] = [...$line, 'index' => $index];
            } elseif ($line['heading'] === null && preg_match('/^(?:tipo(?: de equipo)?|type(?: d[’\x27]équipement)?)\h*:\h*(.+)$/iu', $line['text'], $hint)) {
                $row['hint'] = trim($hint[1]);
                $sources[$index] = 'metadata';
            } elseif ($beforeRubrics && $line['heading'] === null && filled($line['text'])) {
                $row['direct_text'][$index] = $line['text'];
            }
            unset($row);
        }

        return [$parsed, $sources, $warnings, $deletionProtection];
    }

    private function equipment(array $row, string $section, string $sectionLabel, array $types, ?array $defaultType, array $eligible, array $positions, array $corrections, array $aliases, array &$targets, array &$sources, array &$warnings): array
    {
        $location = $sectionLabel.' / '.EquipmentTag::label($section, $row['tag'], $row['description']);
        $equipmentId = (string) Str::uuid();
        $targetLocation = ['section' => $section, 'tag' => $row['tag'], 'equipment' => $equipmentId];
        $titles = [];
        foreach ($eligible as $definition) {
            $titles[WordRubricContent::label($definition['label'])][] = $definition;
        }
        $resolved = [];
        foreach ($row['rubrics'] as $index => $rubric) {
            if ($rubric['lines'] !== []) {
                $resolved[$index] = $this->rubricId($rubric['title'], $titles, $eligible, $aliases, $corrections[$index] ?? null);
            }
        }
        $candidates = $this->compatibleTypes($types, $row['hint'], array_filter($resolved));
        $withText = $row['direct_text'] === [] ? [] : array_filter($candidates,
            fn (array $candidate): bool => in_array(EquipmentText::ID, array_column($candidate['rubrics'], 'id'), true));
        $candidates = $withText === [] ? $candidates : $withText;
        $type = count($candidates) === 1 ? reset($candidates) : $defaultType;
        $importText = $row['direct_text'] !== [] && ($type === null
            ? $withText !== []
            : in_array(EquipmentText::ID, array_column($type['rubrics'], 'id'), true));
        if ($type === null) {
            $warnings[] = $location.' — Type d’équipement à confirmer.';
        }
        $allowed = $type === null ? $eligible : array_intersect_key($eligible, array_column($type['rubrics'], null, 'id'));
        $rubrics = [];

        foreach ($row['rubrics'] as $index => $rubric) {
            if ($rubric['lines'] === []) {
                continue;
            }
            $id = $resolved[$index] ?? $this->rubricId($rubric['title'], $titles, $allowed, $aliases, null);
            if ($id === null || ! isset($allowed[$id])) {
                if (isset($corrections[$index])) {
                    throw new InvalidArgumentException($location.' — La rubrique sélectionnée n’est pas compatible avec cet équipement.');
                }
                $sources[$index] = 'ambiguous';
                $warnings[] = $location.' — Rubrique inconnue ou indisponible « '.$rubric['title'].' ».';
                $targets[$index] = $this->rubricTarget($allowed, $targetLocation, $rubric);

                continue;
            }
            if (isset($corrections[$index])) {
                $sources[$index] = 'corrected';
                $targets[$index] = $this->rubricTarget($allowed, $targetLocation, $rubric);
            }
            if (isset($rubrics[$id])) {
                $warnings[] = $location.' — Rubrique en double « '.$rubric['title'].' ».';
                $sources[$index] = 'ambiguous';
                $targets[$index] = $this->rubricTarget(array_diff_key($allowed, $rubrics), $targetLocation, $rubric);

                continue;
            }

            $definition = $allowed[$id];
            $review = $this->content->review($definition['groups'], $rubric['lines'], $corrections);
            $sources = array_replace($sources, $review['sources']);
            foreach ($review['targets'] as $line => $target) {
                $targets[$line] = ['kind' => 'group', ...$target, ...$targetLocation, 'rubric' => $id];
            }
            foreach ($review['warnings'] as $warning) {
                $warnings[] = $location.' / '.$definition['label'].' — '.$warning;
            }
            if ($review['content'] !== []) {
                $rubrics[$id] = ['type' => 'rubric_'.$id, 'data' => [
                    '_tracking_id' => (string) Str::uuid(), 'rubric_id' => $id, 'content' => $review['content'],
                ]];
            }
        }
        foreach (array_keys($row['rubrics']) as $index) {
            if (isset($targets[$index]) && ! isset($corrections[$index])) {
                $targets[$index]['options'] = array_diff_key($targets[$index]['options'], $rubrics);
            }
        }
        uksort($rubrics, fn (int $a, int $b): int => $positions[$a] <=> $positions[$b]);
        if ($row['direct_text'] !== []) {
            foreach (array_keys($row['direct_text']) as $index) {
                $sources[$index] = $importText ? 'equipment_text' : 'unsupported_equipment_text';
            }
            if ($importText) {
                $rubrics = [EquipmentText::ID => [
                    'type' => EquipmentText::BLOCK, 'data' => [
                        '_tracking_id' => (string) Str::uuid(), 'rubric_id' => EquipmentText::ID,
                        'content' => [EquipmentText::GROUP => [[
                            'type' => 'paragraph', 'data' => [
                                '_tracking_id' => (string) Str::uuid(), 'text' => implode("\n", $row['direct_text']),
                            ],
                        ]]],
                    ],
                ]] + $rubrics;
            } else {
                $warnings[] = $location.' — '.__('Le type d’équipement ne permet pas le texte direct.');
            }
        }

        return [
            '_tracking_id' => $equipmentId, 'equipment_type_id' => $type['id'] ?? null,
            'tag' => $row['tag'], 'description' => $row['description'] ?: null, 'rubrics' => array_values($rubrics),
        ];
    }

    private function rubricTarget(array $allowed, array $location, array $rubric): array
    {
        $formats = [];
        foreach ($rubric['lines'] as $line) {
            if ($line['heading'] === null) {
                $formats[($line['depth'] ?? 0) > 0 ? 'nested_list' : $line['kind']] = true;
            }
        }
        ksort($formats);

        return ['kind' => 'rubric', 'options' => array_column($allowed, 'label', 'id'), ...$location, 'title' => $rubric['title'], 'formats' => array_keys($formats)];
    }

    private function rubricId(string $title, array $titles, array $allowed, array $aliases, ?string $manual): ?int
    {
        if ($manual !== null) {
            return isset($allowed[$manual]) ? (int) $manual : null;
        }
        $key = WordRubricContent::label($title);
        $matches = array_filter($titles[$key] ?? [], fn (array $rubric): bool => isset($allowed[$rubric['id']]));
        if (count($matches) === 1) {
            return (int) reset($matches)['id'];
        }
        $alias = $aliases[hash('sha256', $key)] ?? null;

        return isset($allowed[$alias]) ? (int) $alias : null;
    }

    private function defaultEquipmentType(array $types, array $preferredCodes): ?array
    {
        if ($preferredCodes === []) {
            return null;
        }

        $preferredCodes = array_map(WordRubricContent::label(...), $preferredCodes);
        foreach (['code', 'label'] as $field) {
            $byName = [];
            foreach ($types as $type) {
                $byName[WordRubricContent::label($type[$field])][] = $type;
            }
            foreach ($preferredCodes as $code) {
                if (count($byName[$code] ?? []) === 1) {
                    return $byName[$code][0];
                }
            }
        }

        return null;
    }

    private function compatibleTypes(array $types, ?string $hint, array $rubrics): array
    {
        $key = WordRubricContent::label($hint ?? '');

        return array_filter($types, fn (array $type): bool => $key !== ''
            ? in_array($key, [WordRubricContent::label($type['code']), WordRubricContent::label($type['label'])], true)
            : array_diff($rubrics, array_column($type['rubrics'], 'id')) === []);
    }
}
