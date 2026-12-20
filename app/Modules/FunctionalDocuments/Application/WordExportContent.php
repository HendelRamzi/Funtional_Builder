<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Modules\ContentConfiguration\Application\AlarmDelayText;
use App\Modules\FunctionalDocuments\Domain\DocumentContent;

/** Projette le contenu enregistré et ses définitions historiques en paragraphes Word. */
final class WordExportContent
{
    public function __construct(private AlarmDelayText $alarmDelayText) {}

    public function paragraphs(DocumentContent $content): iterable
    {
        foreach ($this->active($content->sections) as $section) {
            yield ['style' => 'section', 'text' => ['section_name' => $section['label']]];
            foreach ($this->active($section['equipments']) as $equipment) {
                yield ['style' => 'equipment', 'text' => [
                    'equipment_tag' => $equipment['tag'],
                    'equipment_description' => $equipment['description'] ?? '',
                ]];
                foreach ($this->active($equipment['rubrics']) as $rubric) {
                    yield ['style' => 'rubric', 'text' => ['rubric_name' => $rubric['definition']['label']]];
                    foreach ($rubric['definition']['groups'] as $group) {
                        $paragraphs = [];
                        foreach ($this->active($rubric['content'][$group['key']] ?? []) as $block) {
                            array_push($paragraphs, ...$this->block($block, $group['item_format'] ?? null));
                        }
                        if ($paragraphs !== [] && filled($group['label'] ?? null)) {
                            yield ['style' => 'block_title', 'text' => ['block_title' => $group['label']]];
                        }
                        yield from $paragraphs;
                    }
                }
            }
        }
    }

    private function block(array $block, ?string $format): iterable
    {
        $data = $block['data'];
        if ($block['type'] === 'paragraph') {
            if (filled($data['text'] ?? null)) {
                yield ['style' => 'paragraph', 'text' => ['paragraph_text' => $data['text']]];
            }

            return;
        }

        if ($format === 'alarms') {
            foreach ($this->active($data['alarms'] ?? []) as $alarm) {
                if (filled($alarm['code'] ?? null) && filled($alarm['value'] ?? null)) {
                    yield $this->listParagraph(trim($alarm['code'].' – '.$alarm['value'].' '.($data['unit'] ?? '%'))
                        .$this->alarmDelayText->suffix($alarm['delay'] ?? null), 0);
                }
            }

            return;
        }

        yield from $this->items($data['items'] ?? [], $format, $block['type'] === 'numbered_list' ? $data['id'] : null);
    }

    private function items(array $items, ?string $format, ?string $numberedList, int $depth = 0): iterable
    {
        foreach ($this->active($items) as $item) {
            $text = match ($format) {
                'parameters', 'timers' => implode(' – ', array_filter([
                    $item['code'] ?? null, $item['value'] ?? null, $item['description'] ?? null,
                ], filled(...))),
                default => $item['text'] ?? '',
            };
            if (filled($text)) {
                yield $this->listParagraph($text, $depth, $item['show_bullet'] ?? true, $numberedList);
            }
            yield from $this->items($item['children'] ?? [], $format, null, $depth + 1);
        }
    }

    private function listParagraph(string $text, int $depth, bool $bullet = true, ?string $numberedList = null): array
    {
        return [
            'style' => 'list_'.min($depth, 2),
            'text' => ['list_item_level_'.min($depth, 2) => $text],
            'level' => $depth,
            'bullet' => $bullet,
            'numbered_list' => $numberedList,
        ];
    }

    private function active(array $rows): array
    {
        return array_filter($rows, fn (array $row): bool => blank($row['deleted_at'] ?? $row['data']['deleted_at'] ?? null));
    }
}
