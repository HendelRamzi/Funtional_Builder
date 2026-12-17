<?php

namespace App\Filament\Pages;

use App\Filament\Support\RevisionedItems;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/** Bac à sable de composition : aucune donnée n’est écrite en base. */
class LegacyDocumentBuilderDemo extends Page
{
    public static function canAccess(): bool
    {
        return auth()->user()?->can('prototype.access') ?? false;
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.document-builder-demo';

    protected Width|string|null $maxContentWidth = Width::Full;

    /** La section est l’unique source du type de ses équipements. */
    private const SECTION_TYPES = [
        'valve' => 'Valves',
        'motor' => 'Moteurs',
        'pid' => 'Controladores',
        'indicator' => 'Indicadores',
    ];

    /** Ordre fixe de démonstration, partagé par la saisie et sa validation. */
    private const RUBRICS = [
        'generalites' => 'Généralités',
        'marcha_paro' => 'Marcha-paro',
        'commande' => 'Modes de commande',
        'alarmes' => 'Alarmas',
        'enclavements' => 'Enclavements',
    ];

    /** @var array<string, mixed> */
    public array $data = [];

    /** Garde-fou technique du prototype, pas une limite métier définitive. */
    private const MAX_LIST_DEPTH = 6;

    /** Recharge les deux vannes fictives à chaque ouverture du prototype. */
    public function mount(): void
    {
        $this->form->fill($this->demoDocument());
    }

    /** Trois colonnes sur quatre à gauche, pleine largeur sur petit écran. */
    public function form(Schema $schema): Schema
    {
        $blocks = [];

        foreach (self::SECTION_TYPES as $type => $label) {
            $blocks[] = Block::make($type)
                ->label($label)
                ->maxItems(1)
                ->schema([$this->equipmentRepeater($label)]);
        }

        return $schema->statePath('data')
            ->columns(['default' => 1, 'lg' => 4])
            ->components([
                Group::make([
                    Builder::make('sections')->hiddenLabel()
                        ->blocks($blocks)->blockNumbers(false)->collapsible()
                        ->reorderable(false)
                        ->deletable(false)
                        ->addActionLabel(__('Ajouter une section'))
                        ->addBetweenAction(fn (Action $action): Action => $action->hidden())
                        ->minItems(1),
                ])->columnSpan(['default' => 1, 'lg' => 3]),
            ]);
    }

    /** Aucun champ de type : tous les équipements héritent de leur section. */
    private function equipmentRepeater(string $sectionLabel): Repeater
    {
        return Repeater::make('equipments')->hiddenLabel()
            ->schema([
                $this->revisionField(),
                Hidden::make('_restore_revision'),
                TextInput::make('tag')->label(__('Tag'))->required()->maxLength(50)->distinct()->live(onBlur: true)
                    ->readOnly(fn (Get $get): bool => $get('_revision') === 'deleted')
                    ->extraInputAttributes(fn (Get $get): array => $this->revisionAttributes($get('_revision'))),
                TextInput::make('description')->label(__('Description'))->required()->maxLength(255)
                    ->readOnly(fn (Get $get): bool => $get('_revision') === 'deleted')
                    ->extraInputAttributes(fn (Get $get): array => $this->revisionAttributes($get('_revision'))),
                $this->rubricsBuilder(),
            ])->columns(2)
            ->itemLabel(fn (array $state): HtmlString => $this->revisionLabel(
                ($state['tag'] ?? __('Nouvel équipement')).' — '.($state['description'] ?? __('À compléter')),
                $state['_revision'] ?? 'added',
            ))
            ->collapsible()->reorderable(false)
            ->addActionLabel('Ajouter un équipement — '.$sectionLabel)
            ->deleteAction(fn (Action $action): Action => $action->requiresConfirmation()
                ->visible(fn (array $arguments, Repeater $component): bool => ($component->getRawState()[$arguments['item']]['_revision'] ?? null) !== 'deleted')
                ->action(function (array $arguments, Repeater $component): void {
                    $items = $component->getRawState();
                    $key = $arguments['item'];
                    if (! isset($items[$key])) {
                        return;
                    }
                    // Un ajout annulé n’a pas à apparaître comme suppression historique.
                    if (($items[$key]['_revision'] ?? null) === 'added') {
                        unset($items[$key]);
                    } else {
                        $items[$key]['_restore_revision'] = $items[$key]['_revision'];
                        $items[$key]['_revision'] = 'deleted';
                        foreach ($items[$key]['rubrics'] as &$rubric) {
                            $rubric['data']['_equipment_restore_revision'] = $rubric['data']['_revision'];
                            $rubric['data']['_revision'] = 'deleted';
                        }
                        unset($rubric);
                    }
                    $component->rawState($items);
                }))
            ->extraItemActions([
                fn (): Action => Action::make('restoreEquipment')->label(__('Restaurer'))->icon(Heroicon::ArrowUturnLeft)
                    ->visible(fn (array $arguments, Repeater $component): bool => ($component->getRawState()[$arguments['item']]['_revision'] ?? null) === 'deleted')
                    ->action(function (array $arguments, Repeater $component): void {
                        $items = $component->getRawState();
                        $key = $arguments['item'];
                        $items[$key]['_revision'] = $items[$key]['_restore_revision'] ?? 'unchanged';
                        foreach ($items[$key]['rubrics'] as &$rubric) {
                            $rubric['data']['_revision'] = $rubric['data']['_equipment_restore_revision'] ?? 'unchanged';
                        }
                        unset($rubric);
                        $component->rawState($items);
                    }),
            ])
            ->defaultItems(0)->columnSpanFull();
    }

    /** Les rubriques se modifient en modale, mais leur ordre reste imposé. */
    private function rubricsBuilder(): Builder
    {
        $blocks = [];

        foreach (self::RUBRICS as $type => $label) {
            $blocks[] = Block::make($type)
                ->label(fn (?array $state): HtmlString => $this->revisionLabel($label, $state['_revision'] ?? 'added'))
                ->maxItems(1)
                ->schema([$this->revisionField(), Hidden::make('_restore_revision'), Hidden::make('_equipment_restore_revision'), $type === 'alarmes' ? $this->alarmsRepeater() : $this->contentBuilder()])
                ->preview('filament.pages.partials.document-rubric-preview');
        }

        return Builder::make('rubrics')->label(__('Rubriques'))->blocks($blocks)
            ->blockPreviews()->blockNumbers(false)->collapsible()
            ->addable(false)->deletable(false)->reorderable(false)
            ->editAction(fn (Action $action): Action => $action->visible(fn (array $arguments, Builder $component): bool => ($component->getRawState()[$arguments['item']]['data']['_revision'] ?? null) !== 'deleted'))
            ->extraItemActions([
                // Chaque rubrique clonée reçoit ses propres instances d’actions.
                fn (): Action => Action::make('deleteRubric')->label(__('Supprimer la rubrique'))->icon(Heroicon::Trash)->color('danger')->requiresConfirmation()
                    ->visible(fn (array $arguments, Builder $component): bool => ($component->getRawState()[$arguments['item']]['data']['_revision'] ?? null) !== 'deleted')
                    ->action(function (array $arguments, Builder $component): void {
                        $items = $component->getRawState();
                        $key = $arguments['item'];
                        $items[$key]['data']['_restore_revision'] = $items[$key]['data']['_revision'];
                        $items[$key]['data']['_revision'] = 'deleted';
                        $component->rawState($items);
                    }),
                fn (): Action => Action::make('restoreRubric')->label(__('Restaurer la rubrique'))->icon(Heroicon::ArrowUturnLeft)
                    ->visible(fn (array $arguments, Builder $component): bool => ! $this->equipmentIsDeleted($component)
                        && ($component->getRawState()[$arguments['item']]['data']['_revision'] ?? null) === 'deleted')
                    ->action(function (array $arguments, Builder $component): void {
                        $items = $component->getRawState();
                        $key = $arguments['item'];
                        $items[$key]['data']['_revision'] = $items[$key]['data']['_restore_revision'] ?? 'unchanged';
                        $component->rawState($items);
                    }),
            ])
            ->default($this->emptyRubrics())
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (array_column(array_values($value ?? []), 'type') !== array_keys(self::RUBRICS)) {
                    $fail('Les rubriques doivent conserver leur ordre et leur structure.');
                }
            })
            ->columnSpanFull();
    }

    /** Les choix contrôlés produisent un texte espagnol au format déterministe. */
    private function alarmsRepeater(): Repeater
    {
        return Repeater::make('alarms')->label(__('Alarmas'))->schema([
            Select::make('code')->label(__('Type d’alarme'))->options([
                'AH' => 'AH (Alarme high)',
                'AL' => 'AL (Alarme low)',
                'WH' => 'WH (Warning high)',
                'WL' => 'WL (Warning low)',
            ])->required()->distinct()->disableOptionsWhenSelectedInSiblingRepeaterItems(),
            TextInput::make('value')->label(__('Valeur'))->numeric()->step('any')->suffix('%')->required(),
            TextInput::make('delay')->label(__('Retard d’activation (facultatif)'))->numeric()->step('any')->minValue(0)->suffix('s')->nullable(),
        ])->columns(3)->defaultItems(0)->maxItems(4)
            ->addActionLabel(__('Ajouter une alarme'))->columnSpanFull();
    }

    /** Les rubriques libres partagent les mêmes formats, dont les listes imbriquées. */
    private function contentBuilder(): Builder
    {
        $blocks = [
            Block::make('heading')->label(__('Titre libre'))->schema([
                TextInput::make('text')->label(__('Titre'))->required()->maxLength(255),
            ]),
            Block::make('paragraph')->label(__('Paragraphe'))->schema([
                Textarea::make('text')->label(__('Texte'))->required()->rows(4)->maxLength(10000),
            ]),
            Block::make('bullet_list')->label(__('Liste à puces'))->schema([$this->listItems()]),
            Block::make('numbered_list')->label(__('Liste numérotée'))->schema([$this->listItems()]),
            Block::make('nested_list')->label(__('Liste imbriquée'))->schema([$this->nestedListItems()]),
        ];

        foreach ($blocks as $block) {
            $label = $block->getLabel();
            $fields = $block->getDefaultChildComponents();
            foreach ($fields as $field) {
                if ($field instanceof TextInput || $field instanceof Textarea) {
                    $this->trackedText($field);
                }
            }
            $block->label(fn (?array $state): HtmlString => $this->revisionLabel($label, $state['_revision'] ?? 'added'))
                ->schema([...RevisionedItems::fields(), ...$fields]);
        }

        return RevisionedItems::configure(Builder::make('content')->label(__('Contenu de la rubrique'))->blocks($blocks)
            ->addActionLabel(__('Ajouter un format de contenu'))->collapsible()->minItems(1)->columnSpanFull());
    }

    /** Chaque élément peut recevoir sa propre sous-liste, sans signification imposée. */
    private function nestedListItems(int $level = 1): Repeater
    {
        $text = $level === 1
            ? TextInput::make('text')->label(__('Texte de l’élément'))->maxLength(1000)
            : Textarea::make('text')->label(__('Texte du sous-élément'))->rows(2)->maxLength(2000);
        $fields = [
            ...RevisionedItems::fields(),
            $this->trackedText($text->required()),
            Toggle::make('show_bullet')->label(__('Afficher la puce'))->default(true)
                ->disabled(fn (Toggle $component): bool => RevisionedItems::status($component) === 'deleted')->dehydrated(),
        ];

        if ($level < self::MAX_LIST_DEPTH) {
            $fields[] = $this->nestedListItems($level + 1);
        }

        return RevisionedItems::configure(Repeater::make($level === 1 ? 'items' : 'children')
            ->label(__('Éléments de niveau :level', ['level' => $level]))
            ->schema($fields)
            ->itemLabel(fn (array $state): HtmlString => $this->revisionLabel($state['text'] ?? 'Nouvel élément', $state['_revision'] ?? 'added'))
            ->collapsible()
            ->defaultItems($level === 1 ? 1 : 0)
            ->minItems($level === 1 ? 1 : 0)
            ->addActionLabel($level === 1 ? __('Ajouter un élément') : 'Ajouter un sous-élément — niveau '.$level));
    }

    /** Même structure pour les listes à puces et les listes numérotées. */
    private function listItems(): Repeater
    {
        return RevisionedItems::configure(Repeater::make('items')->label(__('Éléments de la liste'))->schema([
            ...RevisionedItems::fields(),
            $this->trackedText(Textarea::make('text')->label(__('Texte'))->required()->rows(2)->maxLength(2000)),
        ])->itemLabel(fn (array $state): HtmlString => $this->revisionLabel($state['text'] ?? 'Nouvel élément', $state['_revision'] ?? 'added'))
            ->addActionLabel(__('Ajouter une ligne'))->defaultItems(1)->minItems(1));
    }

    /** Lecture seule et style partagés, y compris dans une modale imbriquée. */
    private function trackedText(TextInput|Textarea $field, bool $bold = false): TextInput|Textarea
    {
        return $field->readOnly(fn (TextInput|Textarea $component): bool => RevisionedItems::status($component) === 'deleted')
            ->extraInputAttributes(fn (TextInput|Textarea $component): array => [
                'style' => ($bold ? 'font-weight: 700; ' : '').($this->revisionAttributes(RevisionedItems::status($component))['style'] ?? ''),
            ]);
    }

    /** Vérifie aussi côté serveur les sections et l’absence de type par équipement. */
    public function validateDocument(): void
    {
        $this->validate([
            'data.sections.*.type' => ['required', 'in:'.implode(',', array_keys(self::SECTION_TYPES)), 'distinct'],
            'data.sections.*.data.equipments.*' => ['array:tag,description,rubrics,_revision,_restore_revision'],
        ]);
        $state = $this->form->getState();
        $count = array_sum(array_map(fn (array $section): int => count($section['data']['equipments'] ?? []), $state['sections']));

        Notification::make()->title(__('Formulaire valide'))
            ->body($count.' équipements vérifiés. Aucun enregistrement en base.')
            ->success()->send();
    }

    /** Réinitialisation explicite des données fictives du prototype. */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('resetDemo')->label(__('Recharger les exemples'))->color('gray')
                ->requiresConfirmation()
                ->modalDescription(__('Les modifications de ce prototype seront remplacées par les deux vannes initiales.'))
                ->action(fn () => $this->form->fill($this->demoDocument())),
        ];
    }

    /** @return array{sections: array<array<string, mixed>>} */
    private function demoDocument(): array
    {
        $equipments = [];

        foreach (['XV-101' => 'Isolement de l’arrivée eau brute', 'XV-102' => 'Dérivation vers le bassin tampon'] as $tag => $description) {
            $rubrics = $this->emptyRubrics('unchanged');
            $rubrics[0]['data']['content'][0]['data']['text'] = "$tag — $description. Cette vanne est commandée depuis la supervision.";
            $rubrics[1]['data']['content'] = $tag === 'XV-101' ? [
                ['type' => 'heading', 'data' => ['text' => 'Marcha (AND)']],
                [
                    'type' => 'nested_list',
                    'data' => [
                        'items' => [
                            [
                                'text' => 'Mode automatique actif',
                                'show_bullet' => true,
                                'children' => [
                                    ['text' => 'OR', 'show_bullet' => false, 'children' => $this->lines(['Demande opérateur', 'Autorisation distante reçue'])],
                                ],
                            ],
                            ['text' => 'Absence de défaut local', 'show_bullet' => true, 'children' => []],
                        ],
                    ],
                ],
                ['type' => 'heading', 'data' => ['text' => 'Paro']],
                $this->listBlock('bullet_list', ['Arrêt de sécurité', 'Fermeture sur demande opérateur']),
            ] : [$this->listBlock('bullet_list', ['Ouverture sur demande de la séquence automatique', 'Autorisation si aucun défaut n’est actif', 'Fermeture sur demande opérateur ou arrêt procédé'])];
            $rubrics[2]['data']['content'][0]['data']['text'] = 'Le sélecteur local est prioritaire. En mode distant, les commandes sont accessibles depuis la supervision.';
            $rubrics[3]['data']['alarms'] = [
                ['code' => 'AH', 'value' => 100, 'delay' => $tag === 'XV-102' ? 20 : null],
                ['code' => 'AL', 'value' => 15, 'delay' => null],
            ];
            $rubrics[4]['data']['content'] = $tag === 'XV-101' ? [
                ['type' => 'heading', 'data' => ['text' => 'Autorisation de manœuvre']],
                [
                    'type' => 'nested_list',
                    'data' => [
                        'items' => [
                            ['text' => 'Absence de consignation de la vanne', 'show_bullet' => true, 'children' => []],
                            ['text' => 'Au moins un circuit disponible', 'show_bullet' => false, 'children' => $this->lines(['Niveau du bassin disponible', 'Circuit de dérivation autorisé'])],
                        ],
                    ],
                ],
            ] : [$this->listBlock('bullet_list', ['Interdiction de manœuvre pendant une consignation', 'Fermeture sur arrêt de sécurité de la zone'])];
            foreach ($rubrics as &$rubric) {
                foreach ($rubric['data']['content'] ?? [] as $index => $block) {
                    $block['data']['_revision'] = 'unchanged';
                    if (isset($block['data']['items'])) {
                        $block['data']['items'] = $this->baselineList($block['data']['items']);
                    }
                    $rubric['data']['content'][$index] = $block;
                }
            }
            unset($rubric);
            $equipments[] = ['tag' => $tag, 'description' => $description, 'rubrics' => $rubrics, '_revision' => 'unchanged'];
        }

        return ['sections' => [['type' => 'valve', 'data' => ['equipments' => $equipments]]]];
    }

    /** Marque les lignes initiales comme référence, sans figer de modèle persistant. */
    private function baselineList(array $items): array
    {
        foreach ($items as &$item) {
            $item['_revision'] = 'unchanged';
            if (! empty($item['children'])) {
                $item['children'] = $this->baselineList($item['children']);
            }
        }
        unset($item);

        return $items;
    }

    /** @return array<array{type: string, data: array<string, mixed>}> */
    private function emptyRubrics(string $revision = 'added'): array
    {
        $rubrics = [];

        foreach (self::RUBRICS as $type => $label) {
            $rubrics[] = [
                'type' => $type,
                'data' => [
                    '_revision' => $revision,
                    ...($type === 'alarmes' ? ['alarms' => []]
                        : ['content' => [['type' => 'paragraph', 'data' => ['text' => '']]]]),
                ],
            ];
        }

        return $rubrics;
    }

    /** Statut de démonstration uniquement, sans modèle de révision persistant. */
    private function revisionField(): Hidden
    {
        return Hidden::make('_revision')->default('added')->in(['unchanged', 'added', 'deleted']);
    }

    /** Lit l’état courant, même si le schéma imbriqué était déjà mis en cache. */
    private function equipmentIsDeleted(Builder $component): bool
    {
        $path = (string) str($component->getStatePath())->after('data.')->beforeLast('.rubrics');

        return data_get($component->getLivewire()->data, $path.'._revision') === 'deleted';
    }

    /** Le style porte aussi un libellé pour distinguer les états sans la couleur seule. */
    private function revisionLabel(string $label, string $revision): HtmlString
    {
        $attributes = $this->revisionAttributes($revision);
        $suffix = match ($revision) {
            'added' => ' — Nouveau',
            'deleted' => ' — Supprimé',
            default => '',
        };

        return new HtmlString('<span style="'.e($attributes['style'] ?? '').'">'.e($label.$suffix).'</span>');
    }

    /** @return array<string, string> */
    private function revisionAttributes(?string $revision): array
    {
        return match ($revision) {
            'added' => ['style' => 'color: #dc2626'],
            'deleted' => ['style' => 'color: #dc2626; text-decoration: line-through'],
            default => [],
        };
    }

    /**
     * @param  array<string>  $texts
     * @return array{type: string, data: array{items: array<array{text: string}>}}
     */
    private function listBlock(string $type, array $texts): array
    {
        return ['type' => $type, 'data' => ['items' => $this->lines($texts)]];
    }

    /**
     * @param  array<string>  $texts
     * @return array<array{text: string}>
     */
    private function lines(array $texts): array
    {
        return array_map(fn (string $text): array => ['text' => $text], $texts);
    }

    public static function getNavigationLabel(): string|Htmlable
    {
        return __('Test Builder / Repeater');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Construction du document — prototype Filament');
    }
}
