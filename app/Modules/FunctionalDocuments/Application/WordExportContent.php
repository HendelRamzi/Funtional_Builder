<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Modules\ContentConfiguration\Application\AlarmDelayText;
use App\Modules\FunctionalDocuments\Domain\DocumentContent;

/** Projette le contenu enregistré et ses définitions historiques en paragraphes Word. */
final class WordExportContent
{
    public function __construct(private AlarmDelayText $alarmDelayText, private RevisionContent $revisionContent) {}

    public function paragraphs(DocumentContent $content, ?array $reference = null): iterable
    {
        $reference = $reference === null ? null : $this->revisionContent->index($reference);
        foreach ($this->trackedRows($content->sections, $reference) as [$section, $sectionChange]) {
            yield ['style' => 'section', 'text' => ['section_name' => $section['label']], 'change' => $sectionChange];
            foreach ($this->trackedRows($section['equipments'], $reference, $sectionChange) as [$equipment, $equipmentChange]) {
                yield ['style' => 'equipment', 'text' => [
                    'equipment_tag' => $equipment['tag'],
                    'equipment_description' => $equipment['description'] ?? '',
                ], 'change' => $equipmentChange];
                foreach ($this->trackedRows($equipment['rubrics'], $reference, $equipmentChange) as [$rubric, $rubricChange]) {
                    yield ['style' => 'rubric', 'text' => ['rubric_name' => $rubric['definition']['label']], 'change' => $rubricChange];
                    foreach ($rubric['definition']['groups'] as $group) {
                        $showTitle = filled($group['label'] ?? null);
                        foreach ($this->trackedRows($rubric['content'][$group['key']] ?? [], $reference, $rubricChange) as [$block, $blockChange]) {
                            $paragraphs = iterator_to_array($this->block($block, $group['item_format'] ?? null, $reference, $blockChange), false);
                            if ($paragraphs !== [] && $showTitle) {
                                yield ['style' => 'block_title', 'text' => ['block_title' => $group['label']], 'change' => $blockChange];
                                $showTitle = false;
                            }
                            yield from $paragraphs;
                        }
                    }
                }
            }
        }
    }

    private function block(array $block, ?string $format, ?array $reference, ?string $change): iterable
    {
        $data = $block['data'];
        if ($block['type'] === 'paragraph') {
            if (filled($data['text'] ?? null)) {
                yield ['style' => 'paragraph', 'text' => ['paragraph_text' => $data['text']], 'change' => $change];
            }

            return;
        }

        if ($format === 'alarms') {
            foreach ($this->trackedRows($data['alarms'] ?? [], $reference, $change) as [$alarm, $alarmChange]) {
                if (filled($alarm['code'] ?? null) && filled($alarm['value'] ?? null)) {
                    yield $this->listParagraph(trim($alarm['code'].' – '.$alarm['value'].' '.($data['unit'] ?? '%'))
                        .$this->alarmDelayText->suffix($alarm['delay'] ?? null), 0, $alarmChange);
                }
            }

            return;
        }

        yield from $this->items($data['items'] ?? [], $format, $reference, $change, $block['type'] === 'numbered_list' ? $data['id'] : null);
    }

    private function items(array $items, ?string $format, ?array $reference, ?string $parentChange, ?string $numberedList, int $depth = 0): iterable
    {
        foreach ($this->trackedRows($items, $reference, $parentChange) as [$item, $change]) {
            $text = match ($format) {
                'parameters', 'timers' => implode(' – ', array_filter([
                    $item['code'] ?? null, $item['value'] ?? null, $item['description'] ?? null,
                ], filled(...))),
                default => $item['text'] ?? '',
            };
            if (filled($text)) {
                yield $this->listParagraph($text, $depth, $change, $item['show_bullet'] ?? true, $numberedList);
            }
            yield from $this->items($item['children'] ?? [], $format, $reference, $change, null, $depth + 1);
        }
    }

    private function listParagraph(string $text, int $depth, ?string $change, bool $bullet = true, ?string $numberedList = null): array
    {
        return [
            'style' => 'list_'.min($depth, 2),
            'text' => ['list_item_level_'.min($depth, 2) => $text],
            'change' => $change,
            'level' => $depth,
            'bullet' => $bullet,
            'numbered_list' => $numberedList,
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

            $change = match (true) {
                $reference === null => null,
                $deleted || $parentChange === 'deleted' => 'deleted',
                $parentChange === 'added' || ! isset($reference[$data['id'] ?? '']) => 'added',
                default => null,
            };

            yield [$row, $change];
        }
    }
}
