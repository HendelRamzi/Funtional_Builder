<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament;

use App\Filament\Support\CollapseActions;
use App\Modules\ContentConfiguration\Application\ListGroupContent;
use App\Modules\ContentConfiguration\Domain\BlockType;
use App\Modules\ContentConfiguration\Domain\RubricDefinition;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** Adaptateur Filament : le domaine ne connaît ni les champs ni Livewire. */
final class RubricFormGenerator
{
    /** @return array<Component> */
    public function generate(RubricDefinition $definition, ?Closure $decorate = null, bool $retainedItems = false): array
    {
        $fields = [];
        $alarmEditor = $retainedItems && in_array('alarms', array_column($definition->groups, 'item_format'), true);
        foreach ($definition->groups as $index => $group) {
            $optional = $group['optional'] ?? false;
            $alarmGroup = $alarmEditor && $group['item_format'] === 'alarms';
            $compactContent = $alarmEditor && $group['item_format'] === 'text'
                && in_array($group['allowed_blocks'][0], ['bullet_list', 'numbered_list'], true);
            $label = $group['label'] ?? __('Contenu');
            // Le compilateur garantit un unique format pour chaque groupe.
            $block = $this->block(BlockType::from($group['allowed_blocks'][0]), $group['max_depth'], $group['max_text_length'], $group['item_format'], $retainedItems, $group['required'] || $optional, $alarmEditor);
            if ($optional || $compactContent) {
                $block->label($label);
            }
            $field = Builder::make('content.'.$group['key'])->label($label)
                ->meta('optional_group', $optional)->hiddenLabel($optional || blank($group['label']))
                ->blocks([$block])->blockNumbers(false)
                ->collapsible((! $alarmGroup || $optional) && $group['allowed_blocks'][0] !== BlockType::NestedList->value)
                ->blockHeaders($optional || (! $alarmGroup && $group['allowed_blocks'][0] !== BlockType::NestedList->value))
                ->extraAttributes($group['allowed_blocks'][0] === BlockType::NestedList->value ? ['class' => 'document-nested-group'] : [])
                ->aboveContent($group['allowed_blocks'][0] === BlockType::NestedList->value
                    ? fn (): HtmlString => new HtmlString(view('filament.pages.partials.nested-list-styles')->render()) : null)
                // Le groupe possède son bloc fixe ; seuls les éléments des listes sont répétables.
                ->default([])
                ->afterStateHydrated(function (Builder $component, ?array $state) use ($group, $optional): void {
                    if ($optional || ! empty($state) || (! $group['required'] && $group['allowed_blocks'][0] === 'paragraph')) {
                        return;
                    }
                    $key = (string) Str::uuid();
                    $component->rawState([$key => ['type' => $group['allowed_blocks'][0], 'data' => []]]);
                    $component->getChildSchema($key)->fill();
                })
                ->addable(fn (Builder $component): bool => $optional && empty($component->getRawState()))
                ->addActionLabel(__('Ajouter « :group »', ['group' => $label]))
                ->addAction(fn (Action $action): Action => $action
                    ->arguments(['block' => $group['allowed_blocks'][0]])
                    ->authorize(fn (Builder $component, array $arguments): bool => $component->isAddable()
                        && ($arguments['block'] ?? null) === $group['allowed_blocks'][0]))
                ->deletable($optional)->reorderable(false)->maxItems(1)
                ->collapseAllAction(CollapseActions::collapse(...))->expandAllAction(CollapseActions::expand(...))
                ->minItems($group['required'] ? 1 : 0)
                ->rule(fn (Builder $component): Closure => function (string $attribute, mixed $value, Closure $fail) use ($group, $optional, $component): void {
                    $deleted = property_exists($component->getLivewire(), 'revisionDeleted') ? $component->getLivewire()->revisionDeleted : [];
                    $active = array_filter($value ?? [], fn (array $block): bool => ! isset($deleted[$block['data']['_tracking_id'] ?? '']));
                    if (($group['required'] || ($optional && $active !== [])) && $group['allowed_blocks'][0] !== 'paragraph'
                        && ! ListGroupContent::hasContent($active, $deleted)) {
                        $fail('Ajoutez au moins un élément à cette liste obligatoire.');
                    }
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
            if ($alarmGroup) {
                $field->extraAttributes(['class' => 'document-alarm-group'.($optional ? '' : ' document-alarm-group-fixed').($index === 0 && ! $optional ? ' document-alarm-group-primary' : '')])
                    ->aboveContent(fn (): HtmlString => new HtmlString(view('filament.pages.partials.document-alarm-editor-styles')->render()));
            } elseif ($compactContent) {
                $field->extraAttributes(['class' => 'document-alarm-content-group']);
            }
            // Le titre du groupe suffit : aucun en-tête technique de bloc supplémentaire.
            $fields[] = ! $optional && $group['allowed_blocks'][0] === BlockType::NestedList->value
                ? Section::make($group['label'])->key('group_'.$group['key'], isInheritable: false)->schema([$field->hiddenLabel()])->columnSpanFull()
                : $field;
        }

        if ($decorate !== null) {
            foreach ($fields as $field) {
                $decorate($field);
            }
        }

        return $fields;
    }

    /** Les schémas sont construits uniquement à partir du catalogue développé. */
    private function block(BlockType $type, int $depth, int $textLimit, string $itemFormat, bool $retainedItems, bool $required, bool $alarmEditor): Block
    {
        $fields = match ($type) {
            BlockType::Paragraph => [Textarea::make('text')->label(__('Texte'))->required()->rows(4)->maxLength($textLimit)],
            BlockType::BulletList => match ($itemFormat) {
                'alarms' => [
                    TextInput::make('unit')->label(__($alarmEditor ? 'Unité commune' : 'Unité commune aux alarmes'))
                        ->extraFieldWrapperAttributes(['class' => 'document-alarm-unit'])
                        ->default('%')->required(fn (Get $get): bool => $required || ! empty($get('alarms')))->maxLength(30)->live(onBlur: true),
                    $this->alarms($retainedItems, $alarmEditor),
                ],
                'parameters' => [$this->structuredItems('P', $textLimit, $required)],
                'timers' => [$this->structuredItems('T', $textLimit, $required)],
                default => [$this->listItems($textLimit, $required, $alarmEditor)],
            },
            BlockType::NumberedList => [$this->listItems($textLimit, $required, $alarmEditor)],
            BlockType::NestedList => [$this->nestedItems(1, $depth, $textLimit, $required)],
        };

        return Block::make($type->value)->label($type->label())->schema($fields);
    }

    /** Les codes sont recalculés par le serveur selon l'ordre propre à cette liste. */
    private function structuredItems(string $prefix, int $textLimit, bool $required): Repeater
    {
        return Repeater::make('items')->label(__('Éléments'))->meta('code_prefix', $prefix)->schema([
            TextInput::make('value')->label(__('Valeur'))->required()->maxLength($textLimit),
            Textarea::make('description')->label(__('Description'))->required()->maxLength($textLimit),
            ...($prefix === 'T' ? [$this->delayFields(), $this->conditionFields()] : []),
        ])->minItems($required ? 1 : 0)->defaultItems($required ? 1 : 0)->reorderableWithButtons()
            ->mutateDehydratedStateUsing(function (array $state) use ($prefix): array {
                $items = array_values($state);
                foreach ($items as $index => &$item) {
                    $item['code'] = $prefix.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
                }
                unset($item);

                return $items;
            });
    }

    private function listItems(int $textLimit, bool $required, bool $compact = false): Repeater
    {
        $text = TextInput::make('text')->label(__('Texte'))->maxLength($textLimit);
        if ($compact) {
            $text->hiddenLabel()->placeholder(__('Ajouter un élément'))
                ->prefixIcon(fn (Get $get): ?Heroicon => $get('_placeholder') ? Heroicon::Plus : null);
        }

        return AutomaticListItems::configure(Repeater::make('items')->label(__('Éléments'))->schema([
            AutomaticListItems::text($text),
            AutomaticListItems::marker(),
        ])->minItems($required ? 1 : 0)
            ->extraAttributes($compact ? ['class' => 'document-alarm-content'] : [])
            ->hiddenLabel($compact));
    }

    /** Seule la profondeur configurée génère des sous-listes supplémentaires. */
    private function nestedItems(int $level, int $depth, int $textLimit, bool $required): Repeater
    {
        $text = AutomaticListItems::text(TextInput::make('text')->label(__('Texte de l’élément'))->hiddenLabel()
            ->placeholder(__('Texte de l’élément'))->maxLength($textLimit));
        if ($level < $depth) {
            $text->suffixAction(Action::make('addChild')->label(__('Ajouter un sous-élément'))
                ->tooltip(__('Ajouter un sous-élément'))->icon(Heroicon::ArrowTurnDownRight)
                ->authorize(fn (TextInput $component): bool => ! $component->isDisabled() && ! $component->isReadOnly())
                ->action(function (Get $get, Set $set, TextInput $component): void {
                    abort_if($component->isDisabled() || $component->isReadOnly(), 403);
                    // Une nouvelle ligne est rattachée à ce parent sans modifier ses voisins.
                    $children = $get('children') ?? [];
                    if ($children === []) {
                        $children[(string) Str::uuid()] = AutomaticListItems::proposal();
                    }
                    $set('children', $children);
                }));
        }
        $fields = [$text, Hidden::make('show_bullet')->default(true), AutomaticListItems::marker()];
        if ($level < $depth) {
            $fields[] = $this->nestedItems($level + 1, $depth, $textLimit, $required);
        }

        return AutomaticListItems::configure(Repeater::make($level === 1 ? 'items' : 'children')->hiddenLabel()->schema($fields)
            ->extraAttributes(['class' => 'document-nested-items'.($level > 1 ? ' document-nested-children' : '')])
            ->hidden(fn (Repeater $component): bool => $level > 1 && empty($component->getRawState()))
            ->dehydratedWhenHidden()
            ->minItems($level === 1 && $required ? 1 : 0)
            ->collapsible(false)->addActionLabel($level === 1 ? __('Ajouter un élément') : __('Ajouter un sous-élément'))
            ->addBetweenAction(fn (Action $action): Action => $action->hidden()));
    }

    private function alarms(bool $retainedItems, bool $compact): Repeater
    {
        $alarms = Repeater::make('alarms')->label(__($compact ? 'Alarmes' : 'Alarmas'))->schema([
            Select::make('code')->label(__('Type'))->options(['AH' => 'AH', 'AL' => 'AL', 'WH' => 'WH', 'WL' => 'WL'])
                ->required()->live(condition: $compact)->when(! $retainedItems, fn (Select $field): Select => $field->disableOptionsWhenSelectedInSiblingRepeaterItems()),
            TextInput::make('value')->label(__('Valeur'))->numeric()->suffix(fn (Get $get): string => $get('../../unit') ?? '%')->required(),
            $this->delayFields($compact),
            $this->conditionFields($compact),
        ])->columns($compact ? ['md' => 2] : 2)->defaultItems(0)->maxItems(4)->addActionLabel(__('Ajouter une alarme'));

        if ($compact) {
            $alarms->extraFieldWrapperAttributes(['class' => 'document-alarm-list'])
                ->itemLabel(function (array $state): HtmlString {
                    $code = $state['code'] ?? null;
                    $label = match ($code) {
                        'AH' => __('Alarme haute'),
                        'AL' => __('Alarme basse'),
                        'WH' => __('Avertissement haut'),
                        'WL' => __('Avertissement bas'),
                        default => __('Nouvelle alarme'),
                    };

                    return new HtmlString(filled($code) ? '<span class="document-alarm-code">'.e($code).'</span> '.e($label) : e($label));
                })
                ->afterLabel(fn (Repeater $component): array => [$component->getAction('add')->icon(Heroicon::Plus)->outlined()])
                ->addBetweenAction(fn (Action $action): Action => $action->hidden());
        }

        return $alarms;
    }

    private function delayFields(bool $compact = false): Group
    {
        return Group::make([
            ($compact ? Toggle::make('delay_enabled')->inline() : Radio::make('delay_enabled')
                ->boolean(__('Avec retard d’activation'), __('Sans retard'))
                ->options([0 => __('Sans retard'), 1 => __('Avec retard d’activation')])
                ->descriptions([
                    0 => 'L’alarme s’active immédiatement.',
                    1 => 'L’alarme s’active après la durée indiquée ci-dessous.',
                ])->columns(1))->label(__('Retard d’activation'))->live()->dehydrated(false)
                ->afterStateHydrated(fn (Toggle|Radio $component, Get $get) => $component->state(filled($get('delay'))))
                ->afterStateUpdated(function (bool $state, Set $set): void {
                    if (! $state) {
                        $set('delay', null);
                    }
                }),
            TextInput::make('delay')->label(__($compact ? 'Durée' : 'Durée du retard'))->numeric()->minValue(1)->suffix('s')
                ->meta('conditionally_required', true)
                ->visible(fn (Get $get): bool => (bool) $get('delay_enabled'))
                ->required(fn (Get $get): bool => (bool) $get('delay_enabled'))
                ->dehydratedWhenHidden()
                ->dehydrateStateUsing(fn (mixed $state, Get $get): mixed => $get('delay_enabled') ? $state : null),
        ])->columnSpan($compact ? 1 : 'full');
    }

    private function conditionFields(bool $compact = false): Group
    {
        return Group::make([
            ($compact ? Toggle::make('condition_enabled')->inline() : Radio::make('condition_enabled')
                ->boolean(__('Avec condition'), __('Sans condition'))->columns(1))
                ->label(__($compact ? 'Condition' : 'Conditionado'))->live()->dehydrated(false)
                ->afterStateHydrated(fn (Toggle|Radio $component, Get $get) => $component->state(filled($get('condition'))))
                ->afterStateUpdated(function (bool $state, Set $set): void {
                    if (! $state) {
                        $set('condition', null);
                    }
                }),
            TextInput::make('condition')->label(__($compact ? 'Expression' : 'Condition'))->trim()->maxLength(255)
                ->meta('conditionally_required', true)
                ->visible(fn (Get $get): bool => (bool) $get('condition_enabled'))
                ->required(fn (Get $get): bool => (bool) $get('condition_enabled'))
                ->dehydratedWhenHidden()
                ->dehydrateStateUsing(fn (mixed $state, Get $get): mixed => $get('condition_enabled') ? $state : null),
        ])->columnSpan($compact ? 1 : 'full');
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
