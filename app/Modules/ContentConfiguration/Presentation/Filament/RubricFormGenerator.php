<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament;

use App\Filament\Support\CollapseActions;
use App\Modules\ContentConfiguration\Domain\BlockType;
use App\Modules\ContentConfiguration\Domain\RubricDefinition;
use Closure;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Str;

/** Adaptateur Filament : le domaine ne connaît ni les champs ni Livewire. */
final class RubricFormGenerator
{
    /** @return array<Builder> */
    public function generate(RubricDefinition $definition, ?Closure $decorate = null, bool $retainedItems = false): array
    {
        $fields = [];
        foreach ($definition->groups as $group) {
            // Le compilateur garantit un unique format pour chaque groupe.
            $block = $this->block(BlockType::from($group['allowed_blocks'][0]), $group['max_depth'], $group['max_text_length'], $group['item_format'], $retainedItems);
            $fields[] = Builder::make('content.'.$group['key'])->label($group['label'] ?? 'Contenu')
                ->hiddenLabel(blank($group['label']))
                ->blocks([$block])->blockNumbers(false)->collapsible()
                // Le groupe possède son bloc fixe ; seuls les éléments des listes sont répétables.
                ->default([])
                ->afterStateHydrated(function (Builder $component, ?array $state) use ($group): void {
                    if (! empty($state) || ! $group['required']) {
                        return;
                    }
                    $key = (string) Str::uuid();
                    $component->rawState([$key => ['type' => $group['allowed_blocks'][0], 'data' => []]]);
                    $component->getChildSchema($key)->fill();
                })
                ->addable(false)->deletable(false)->reorderable(false)->maxItems(1)
                ->collapseAllAction(CollapseActions::collapse(...))->expandAllAction(CollapseActions::expand(...))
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

        if ($decorate !== null) {
            foreach ($fields as $field) {
                $decorate($field);
            }
        }

        return $fields;
    }

    /** Les schémas sont construits uniquement à partir du catalogue développé. */
    private function block(BlockType $type, int $depth, int $textLimit, string $itemFormat, bool $retainedItems): Block
    {
        $fields = match ($type) {
            BlockType::Paragraph => [Textarea::make('text')->label('Texte')->required()->rows(4)->maxLength($textLimit)],
            BlockType::BulletList => match ($itemFormat) {
                'alarms' => [TextInput::make('unit')->label('Unité commune aux alarmes')->default('%')->required()->maxLength(30)->live(onBlur: true), $this->alarms($retainedItems)],
                'parameters' => [$this->structuredItems('P', $textLimit)],
                'timers' => [$this->structuredItems('T', $textLimit)],
                default => [$this->listItems($textLimit)],
            },
            BlockType::NumberedList => [$this->listItems($textLimit)],
            BlockType::NestedList => [$this->nestedItems(1, $depth, $textLimit)],
        };

        return Block::make($type->value)->label($type->label())->schema($fields);
    }

    /** Les codes sont recalculés par le serveur selon l'ordre propre à cette liste. */
    private function structuredItems(string $prefix, int $textLimit): Repeater
    {
        return Repeater::make('items')->label('Éléments')->meta('code_prefix', $prefix)->schema([
            TextInput::make('value')->label('Valeur')->required()->maxLength($textLimit),
            Textarea::make('description')->label('Description')->required()->maxLength($textLimit),
        ])->minItems(1)->defaultItems(1)->reorderableWithButtons()
            ->mutateDehydratedStateUsing(function (array $state) use ($prefix): array {
                $items = array_values($state);
                foreach ($items as $index => &$item) {
                    $item['code'] = $prefix.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
                }
                unset($item);

                return $items;
            });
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
                ->live(debounce: 400),
            Toggle::make('show_bullet')->label('Afficher la puce')->default(true),
        ];
        if ($level < $depth) {
            $fields[] = $this->nestedItems($level + 1, $depth, $textLimit);
        }

        return Repeater::make($level === 1 ? 'items' : 'children')->label('Niveau '.$level)->schema($fields)
            // Le résumé reste visible lorsque le contenu de l'élément est replié.
            ->itemLabel(fn (array $state): string => filled($state['text'] ?? null) ? $state['text'] : 'Nouvel élément')
            ->defaultItems($level === 1 ? 1 : 0)->minItems($level === 1 ? 1 : 0)
            ->collapsible()->addActionLabel('Ajouter un élément — niveau '.$level)
            ->collapseAllAction(CollapseActions::collapse(...))->expandAllAction(CollapseActions::expand(...));
    }

    private function alarms(bool $retainedItems): Repeater
    {
        return Repeater::make('alarms')->label('Alarmas')->schema([
            Select::make('code')->label('Type')->options(['AH' => 'AH', 'AL' => 'AL', 'WH' => 'WH', 'WL' => 'WL'])
                ->required()->when(! $retainedItems, fn (Select $field): Select => $field->disableOptionsWhenSelectedInSiblingRepeaterItems()),
            TextInput::make('value')->label('Valeur')->numeric()->suffix(fn (Get $get): string => $get('../../unit') ?? '%')->required(),
            Group::make([
                // Le choix est un état d'interface, déduit de la valeur existante.
                Radio::make('delay_enabled')->label('Retard d’activation')
                    ->boolean('Avec retard d’activation', 'Sans retard')
                    ->options([0 => 'Sans retard', 1 => 'Avec retard d’activation'])
                    ->descriptions([
                        0 => 'L’alarme s’active immédiatement.',
                        1 => 'L’alarme s’active après la durée indiquée ci-dessous.',
                    ])->columns(1)->live()->dehydrated(false)
                    ->afterStateHydrated(fn (Radio $component, Get $get) => $component->state(filled($get('delay'))))
                    ->afterStateUpdated(function (bool $state, Set $set): void {
                        if (! $state) {
                            $set('delay', null);
                        }
                    }),
                TextInput::make('delay')->label('Durée du retard')->numeric()->minValue(1)->suffix('s')
                    ->visible(fn (Get $get): bool => (bool) $get('delay_enabled'))
                    ->required(fn (Get $get): bool => (bool) $get('delay_enabled'))
                    ->dehydratedWhenHidden()
                    ->dehydrateStateUsing(fn (mixed $state, Get $get): mixed => $get('delay_enabled') ? $state : null),
            ])->columnSpanFull(),
        ])->columns(2)->defaultItems(0)->maxItems(4)->addActionLabel('Ajouter une alarme');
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
