<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament;

use App\Modules\ContentConfiguration\Domain\BlockType;
use App\Modules\ContentConfiguration\Domain\RubricDefinition;
use Closure;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;

/** Adaptateur Filament : le domaine ne connaît ni les champs ni Livewire. */
final class RubricFormGenerator
{
    /** @return array<Builder> */
    public function generate(RubricDefinition $definition): array
    {
        $fields = [];
        foreach ($definition->groups as $group) {
            $blocks = [];
            foreach ($group['allowed_blocks'] as $type) {
                $blocks[] = $this->block(BlockType::from($type), $group['max_depth'], $group['max_text_length']);
            }
            $fields[] = Builder::make('content.'.$group['key'])->label($group['label'])
                ->blocks($blocks)->blockNumbers(false)->collapsible()->default([])
                ->minItems($group['required'] ? 1 : 0)
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($group): void {
                    foreach ($value ?? [] as $block) {
                        if (! is_array($block) || ! in_array($block['type'] ?? null, $group['allowed_blocks'], true)) {
                            $fail('Ce format de contenu n’est pas autorisé pour ce groupe.');

                            return;
                        }
                        if (($block['type'] ?? null) === BlockType::NestedList->value
                            && ! $this->withinDepth($block['data']['items'] ?? [], 1, $group['max_depth'])) {
                            $fail('La profondeur de liste autorisée est dépassée.');

                            return;
                        }
                    }
                })->columnSpanFull();
        }

        return $fields;
    }

    /** Les schémas sont construits uniquement à partir du catalogue développé. */
    private function block(BlockType $type, int $depth, int $textLimit): Block
    {
        $fields = match ($type) {
            BlockType::Heading => [TextInput::make('text')->label('Titre')->required()->maxLength($textLimit)],
            BlockType::Paragraph => [Textarea::make('text')->label('Texte')->required()->rows(4)->maxLength($textLimit)],
            BlockType::BulletList, BlockType::NumberedList => [$this->listItems($textLimit)],
            BlockType::NestedList => [$this->nestedItems(1, $depth, $textLimit)],
            BlockType::Alarms => [$this->alarms()],
        };

        return Block::make($type->value)->label($type->label())->schema($fields);
    }

    private function listItems(int $textLimit): Repeater
    {
        return Repeater::make('items')->label('Éléments')->schema([
            Textarea::make('text')->label('Texte')->required()->rows(2)->maxLength($textLimit),
        ])->defaultItems(1)->minItems(1)->addActionLabel('Ajouter un élément');
    }

    /** Seule la profondeur configurée génère des sous-listes supplémentaires. */
    private function nestedItems(int $level, int $depth, int $textLimit): Repeater
    {
        $fields = [
            Textarea::make('text')->label('Texte de l’élément')->required()->rows(2)->maxLength($textLimit)
                ->extraInputAttributes(['style' => 'font-weight: 700']),
            Toggle::make('show_bullet')->label('Afficher la puce')->default(true),
        ];
        if ($level < $depth) {
            $fields[] = $this->nestedItems($level + 1, $depth, $textLimit);
        }

        return Repeater::make($level === 1 ? 'items' : 'children')->label('Niveau '.$level)->schema($fields)
            ->defaultItems($level === 1 ? 1 : 0)->minItems($level === 1 ? 1 : 0)
            ->collapsible()->addActionLabel('Ajouter un élément — niveau '.$level);
    }

    private function alarms(): Repeater
    {
        return Repeater::make('alarms')->label('Alarmas')->schema([
            Select::make('code')->label('Type')->options(['AH' => 'AH', 'AL' => 'AL', 'WH' => 'WH', 'WL' => 'WL'])
                ->required()->distinct()->disableOptionsWhenSelectedInSiblingRepeaterItems(),
            TextInput::make('value')->label('Valeur')->numeric()->suffix('%')->required(),
            TextInput::make('delay')->label('Retard facultatif')->numeric()->minValue(0)->suffix('s')->nullable(),
        ])->columns(3)->defaultItems(0)->maxItems(4)->addActionLabel('Ajouter une alarme');
    }

    /** Contrôle aussi les sous-listes injectées au-delà des champs rendus. */
    private function withinDepth(mixed $items, int $level, int $depth): bool
    {
        if (! is_array($items) || $level > $depth) {
            return false;
        }
        foreach ($items as $item) {
            if (! is_array($item)) {
                return false;
            }
            if (! empty($item['children']) && ! $this->withinDepth($item['children'], $level + 1, $depth)) {
                return false;
            }
        }

        return true;
    }
}
