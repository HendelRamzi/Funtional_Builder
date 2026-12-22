<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Modules\ContentConfiguration\Application\AlarmDelayText;
use App\Modules\ContentConfiguration\Domain\EquipmentText;
use App\Modules\FunctionalDocuments\Domain\DocumentContent;

/** Projette le contenu enregistré et ses définitions historiques en paragraphes Word. */
final class WordExportContent
{
    public function __construct(private AlarmDelayText $alarmDelayText, private RevisionContent $revisionContent) {}

    public function paragraphs(DocumentContent $content, ?array $reference = null, array $sectionCatalogue = []): iterable
    {
        $reference = $reference === null ? null : $this->revisionContent->index($reference);
        foreach ($this->sections($content, $reference, $sectionCatalogue) as [$section, $sectionChange, $oldSection]) {
            yield $this->paragraph('section', ['section_name' => $section['label']], $sectionChange, ['section_name' => $oldSection['label'] ?? $section['label']]);
            foreach ($this->trackedRows($section['equipments'], $reference, $sectionChange) as [$equipment, $equipmentChange, $oldEquipment]) {
                yield $this->paragraph('equipment', $this->equipmentText($equipment), $equipmentChange, $oldEquipment === null ? [] : $this->equipmentText($oldEquipment));
                $rubrics = $this->trackedRows($equipment['rubrics'], $reference, $equipmentChange);
                $ordered = collect($rubrics)->sortBy(fn (array $row): int => (int) (($row[0]['definition']['id'] ?? null) !== EquipmentText::ID));
                foreach ($ordered as [$rubric, $rubricChange, $oldRubric]) {
                    $label = $rubric['display_name'] ?? $rubric['definition']['label'];
                    if (($rubric['definition']['id'] ?? null) !== EquipmentText::ID) {
                        yield $this->paragraph('rubric', ['rubric_name' => $label], $rubricChange, ['rubric_name' => $oldRubric['display_name'] ?? $oldRubric['definition']['label'] ?? $label]);
                    }

                    $oldGroups = array_column($oldRubric['definition']['groups'] ?? [], 'label', 'key');
                    foreach ($rubric['definition']['groups'] as $group) {
                        $showTitle = filled($group['label'] ?? null);
                        foreach ($this->trackedRows($rubric['content'][$group['key']] ?? [], $reference, $rubricChange) as [$block, $blockChange, $oldData]) {
                            $paragraphs = iterator_to_array($this->block($block, $group['item_format'] ?? null, $reference, $blockChange, $oldData), false);
                            if ($paragraphs !== [] && $showTitle) {
                                yield $this->paragraph('block_title', ['block_title' => $group['label']], $blockChange, ['block_title' => $oldGroups[$group['key']] ?? $group['label']]);
                                $showTitle = false;
                            }
                            yield from $paragraphs;
                        }
                    }
                }
            }
        }
    }

    private function sections(DocumentContent $content, ?array $reference, array $catalogue): iterable
    {
        $tracked = [];
        foreach ($this->trackedRows($content->sections, $reference) as $section) {
            $tracked[$section[0]['family']][] = $section;
        }

        foreach ($catalogue as $code => $label) {
            yield from $tracked[$code] ?? [[['label' => $label, 'equipments' => []], null, null]];
            unset($tracked[$code]);
        }
        foreach ($tracked as $sections) {
            yield from $sections;
        }
    }

    private function equipmentText(array $equipment): array
    {
        return ['equipment_tag' => $equipment['tag'] ?? '', 'equipment_description' => $equipment['description'] ?? ''];
    }

    private function paragraph(string $style, array $text, ?string $change, array $previous = []): array
    {
        $paragraph = ['style' => $style, 'text' => $text, 'change' => $change];
        if ($change === null) {
            foreach ($previous as $key => $old) {
                if ($old !== $text[$key]) {
                    $paragraph['inline'][$key] = $this->replacement($old, $text[$key]);
                }
            }
        }

        return $paragraph;
    }

    private function block(array $block, ?string $format, ?array $reference, ?string $change, ?array $oldData): iterable
    {
        $data = $block['data'];
        if ($block['type'] === 'paragraph') {
            $text = $data['text'] ?? '';
            $oldText = $oldData['text'] ?? '';
            if (filled($text) || filled($oldText)) {
                yield $this->paragraph('paragraph', ['paragraph_text' => $text], $change, $oldData === null ? [] : ['paragraph_text' => $oldText]);
            }

            return;
        }

        if ($format === 'alarms') {
            foreach ($this->trackedRows($data['alarms'] ?? [], $reference, $change) as [$alarm, $alarmChange, $oldAlarm]) {
                $text = $this->alarmText($alarm, $data['unit'] ?? '%');
                $oldText = $oldAlarm === null ? null : $this->alarmText($oldAlarm, $oldData['unit'] ?? '%');
                yield from $this->listParagraphs($text, $oldText, 0, $alarmChange);
            }

            return;
        }

        yield from $this->items($data['items'] ?? [], $format, $reference, $change, $block['type'] === 'numbered_list' ? $data['id'] : null);
    }

    private function alarmText(array $alarm, string $unit): string
    {
        if (blank($alarm['code'] ?? null) || blank($alarm['value'] ?? null)) {
            return '';
        }

        return trim($alarm['code'].' – '.$alarm['value'].' '.$unit).$this->alarmDelayText->suffix($alarm['delay'] ?? null, $alarm['condition'] ?? null);
    }

    private function itemText(array $item, ?string $format): string
    {
        return match ($format) {
            'parameters', 'timers' => implode(' – ', array_filter([
                $item['code'] ?? null, $item['value'] ?? null, $item['description'] ?? null,
            ], filled(...))).($format === 'timers' ? $this->alarmDelayText->suffix($item['delay'] ?? null, $item['condition'] ?? null) : ''),
            default => $item['text'] ?? '',
        };
    }

    private function items(array $items, ?string $format, ?array $reference, ?string $parentChange, ?string $numberedList, int $depth = 0): iterable
    {
        foreach ($this->trackedRows($items, $reference, $parentChange) as [$item, $change, $oldItem]) {
            yield from $this->listParagraphs(
                $this->itemText($item, $format),
                $oldItem === null ? null : $this->itemText($oldItem, $format),
                $depth,
                $change,
                $item['show_bullet'] ?? true,
                $numberedList,
            );
            yield from $this->items($item['children'] ?? [], $format, $reference, $change, null, $depth + 1);
        }
    }

    private function listParagraphs(string $text, ?string $previous, int $depth, ?string $change, bool $bullet = true, ?string $numberedList = null): iterable
    {
        $level = min($depth, 2);
        $field = 'list_item_level_'.$level;
        $paragraph = ['style' => 'list_'.$level, 'level' => $depth, 'bullet' => $bullet, 'numbered_list' => $numberedList];

        if ($change !== null || $previous === null || $previous === $text) {
            if (filled($text)) {
                yield $paragraph + ['text' => [$field => $text], 'change' => $change];
            }

            return;
        }

        $inline = $this->listReplacement($previous, $text);
        if ($inline !== null) {
            yield $paragraph + ['text' => [$field => $text], 'inline' => [$field => $inline]];

            return;
        }

        if (filled($previous)) {
            yield $paragraph + ['text' => [$field => $previous], 'change' => 'deleted'];
        }
        if (filled($text)) {
            yield $paragraph + ['text' => [$field => $text], 'change' => 'added'];
        }
    }

    /** Les mots communs en bordure restent lisibles. Un remplacement complet occupe deux lignes. */
    private function listReplacement(string $old, string $new): ?array
    {
        $oldWords = preg_split('/(\s+)/u', $old, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $newWords = preg_split('/(\s+)/u', $new, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $max = min(count($oldWords), count($newWords));

        $prefix = 0;
        while ($prefix < $max && $oldWords[$prefix] === $newWords[$prefix]) {
            $prefix++;
        }

        $suffix = 0;
        while ($prefix + $suffix < $max && $oldWords[count($oldWords) - 1 - $suffix] === $newWords[count($newWords) - 1 - $suffix]) {
            $suffix++;
        }

        $before = implode('', array_slice($oldWords, 0, $prefix));
        $after = $suffix === 0 ? '' : implode('', array_slice($oldWords, -$suffix));
        if (! preg_match('/[\p{L}\p{N}]/u', $before.$after)) {
            return null;
        }

        return [
            ['text' => $before],
            ...$this->replacement(
                implode('', array_slice($oldWords, $prefix, count($oldWords) - $prefix - $suffix)),
                implode('', array_slice($newWords, $prefix, count($newWords) - $prefix - $suffix)),
            ),
            ['text' => $after],
        ];
    }

    private function replacement(string $old, string $new): array
    {
        return [
            ['text' => $old, 'change' => 'deleted'],
            ['text' => $old !== '' && $new !== '' && ! preg_match('/\s$/u', $old) && ! preg_match('/^\s/u', $new) ? ' ' : ''],
            ['text' => $new, 'change' => 'added'],
        ];
    }

    private function trackedRows(array $rows, ?array $reference, ?string $parentChange = null): iterable
    {
        foreach ($rows as $row) {
            $data = $row['data'] ?? $row;
            $deleted = filled($data['deleted_at'] ?? null);
            if ($reference === null && $deleted) {
                continue;
            }

            $previous = $reference[$data['id'] ?? ''] ?? null;
            $change = match (true) {
                $reference === null => null,
                $deleted || $parentChange === 'deleted' => 'deleted',
                $parentChange === 'added' || $previous === null => 'added',
                default => null,
            };

            yield [$row, $change, $previous];
        }
    }
}
