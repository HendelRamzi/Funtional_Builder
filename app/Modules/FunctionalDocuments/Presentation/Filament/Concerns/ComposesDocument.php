<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Concerns;

use App\Filament\Support\CollapseActions;
use App\Filament\Support\PrototypeRevisions;
use App\Modules\ContentConfiguration\Application\CompileRubricDefinition;
use App\Modules\ContentConfiguration\Application\GetEquipmentConfigurations;
use App\Modules\ContentConfiguration\Application\NormalizeListInput;
use App\Modules\ContentConfiguration\Domain\EquipmentText;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\ContentConfiguration\Presentation\Filament\CatalogueRubricBuilder;
use App\Modules\ContentConfiguration\Presentation\Filament\RubricFormGenerator;
use App\Modules\FunctionalDocuments\Domain\EquipmentTag;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/** Schéma partagé entre démonstration et constructeur persistant. */
trait ComposesDocument
{
    use HasPrototypeComments;

    /** @var array<int, array<string, mixed>> */
    #[Locked]
    public array $configurations = [];

    /** @var array<string, string> */
    #[Locked]
    public array $sectionLabels = [];

    public array $data = [];

    #[Locked]
    public bool $showRevisionChanges = true;

    /** Référence et suppressions de l'essai, inaccessibles aux mises à jour du navigateur. */
    #[Locked]
    public array $revisionReference = [];

    #[Locked]
    public array $revisionDeleted = [];

    #[Locked]
    public array $revisionModalSnapshots = [];

    #[Locked]
    public array $revisionDeletedLocations = [];

    /** @var array<int, int>|null */
    protected ?array $rubricPositions = null;

    public function mount(GetEquipmentConfigurations $catalogue): void
    {
        $this->configurations = $catalogue->all();
        $this->sectionLabels = $catalogue->sections();
        $this->loadRevisionExample();
    }

    private function loadRevisionExample(): void
    {
        $this->revisionDeleted = [];
        $this->revisionModalSnapshots = [];
        $this->revisionDeletedLocations = [];
        $this->form->fill(PrototypeRevisions::identify($this->example()));
        $this->revisionReference = PrototypeRevisions::reference($this->data);
    }

    /** Empêche la modification directe de valeurs conservées comme supprimées. */
    public function updatedData(): void
    {
        $this->protectRevisionDeletions();
    }

    public function protectRevisionDeletions(bool $includeDocument = true): void
    {
        foreach ($this->revisionDeletedLocations as $id => $locations) {
            if (! isset($this->revisionDeleted[$id]) || ($this->revisionDeleted[$id]['_permanent_deletion'] ?? false)) {
                continue;
            }
            foreach ($locations as $path) {
                if ($includeDocument || ! str_starts_with($path, 'data.')) {
                    data_set($this, $path, $this->revisionDeleted[$id]);
                }
            }
        }
        if ($includeDocument) {
            $this->data = PrototypeRevisions::protect($this->data, $this->revisionDeleted);
        }
    }

    public function updatedMountedActions(): void
    {
        $this->protectRevisionDeletions(includeDocument: false);
    }

    /** Annuler une modale annule aussi ses suppressions, sans affecter celles déjà validées. */
    #[Exposed]
    public function unmountAction(bool|string|null $cancelParentActions = null): void
    {
        parent::unmountAction($cancelParentActions);
        krsort($this->revisionModalSnapshots);
        foreach ($this->revisionModalSnapshots as $index => $snapshot) {
            if ($index >= count($this->mountedActions ?? [])) {
                $this->revisionDeleted = $snapshot;
                unset($this->revisionModalSnapshots[$index]);
            }
        }
        $this->revisionDeletedLocations = PrototypeRevisions::locations($this->data, 'data', $this->revisionDeleted);
        foreach ($this->mountedActions ?? [] as $index => $action) {
            foreach (PrototypeRevisions::locations($action['data'] ?? [], 'mountedActions.'.$index.'.data', $this->revisionDeleted) as $id => $paths) {
                $this->revisionDeletedLocations[$id] = [...($this->revisionDeletedLocations[$id] ?? []), ...$paths];
            }
        }
    }

    public function form(Schema $schema, bool $showSectionsLabel = true): Schema
    {
        $sections = [];
        foreach ($this->sectionLabels as $sectionCode => $label) {
            $configurations = collect($this->configurations);
            $types = $configurations->where('section_code', $sectionCode)->pluck('label', 'id')->all();
            $sections[] = Block::make($sectionCode)->label(function (?array $state) use ($label): HtmlString {
                if ($state === null) {
                    return new HtmlString(e($label));
                }

                $title = PrototypeRevisions::line($this, $state, $label, deleted: PrototypeRevisions::deletedId($this, $state['_tracking_id'] ?? ''));

                return new HtmlString('<span class="document-section-title">'.$title.'</span>');
            })->maxItems(fn (Block $block): int => $this->canAddSection($sectionCode) ? PrototypeRevisions::blockLimit($block) : 0)->schema([
                PrototypeRevisions::identity(),
                PrototypeRevisions::collection(Repeater::make('equipments')->hiddenLabel()->schema([
                    PrototypeRevisions::identity(),
                    $this->equipmentIdentityField(TextInput::make('tag')->label(__('Tag'))->live(debounce: 400)),
                    $this->equipmentIdentityField(TextInput::make('description')->label(__('Description'))->live(onBlur: true)),
                    // Le type est choisi à l'ajout et ne se modifie pas dans la carte.
                    Hidden::make('equipment_type_id')->required()->rules([Rule::in(array_keys($this->configurations))]),
                    $this->rubrics($sectionCode),
                ])->columns(2)->defaultItems(0)->reorderable(false)
                    ->extraAttributes(['data-document-equipment-list' => $sectionCode, 'data-document-section-label' => $label])
                    // Métadonnées échappées pour une navigation indépendante des données Livewire.
                    ->itemLabel(function (array $state, string $key): HtmlString {
                        $counts = $this->commentCounts($key, aggregate: true);

                        $id = $state['_tracking_id'] ?? '';
                        $tag = trim($state['tag'] ?? '');
                        $description = trim($state['description'] ?? '');
                        $label = $tag !== '' ? $tag : __('Nouvel équipement');
                        if ($description !== '') {
                            $label .= ' — '.$description;
                        }

                        $reference = $this->revisionReference[$id] ?? [];
                        $original = $reference['tag'] ?? null;
                        $originalDescription = trim($reference['description'] ?? '');
                        if ($original !== null && $originalDescription !== '') {
                            $original .= ' — '.$originalDescription;
                        }

                        $deleted = PrototypeRevisions::deletedId($this, $id);
                        $status = PrototypeRevisions::lineStatus($this, $state, $label, $original, $deleted);
                        $navigationStatus = $status;
                        if ($this->showRevisionChanges && $navigationStatus === null && $reference !== []
                            && ((string) ($reference['description'] ?? '') !== (string) ($state['description'] ?? '')
                                || (string) ($reference['tag'] ?? '') !== (string) ($state['tag'] ?? ''))) {
                            $navigationStatus = 'modified';
                        }
                        $title = in_array($status, ['added', 'deleted'], true)
                            ? view('filament.pages.partials.rubric-revision-title', [
                                'title' => $deleted ? ($original ?? $label) : $label,
                                'status' => $status,
                                'equipment' => true,
                                'tooltip' => PrototypeRevisions::badgeTooltip($this, $state, $status),
                            ])->render()
                            : PrototypeRevisions::line($this, $state, $label, $original, $deleted);

                        $comparesIdentity = $this->showRevisionChanges && $reference !== [] && ! $deleted ? ' data-compare-equipment-identity' : '';

                        return new HtmlString(
                            '<span'.$comparesIdentity.' data-document-equipment="'.e($key).'" data-tag="'.e($state['tag'] ?? '').'" data-description="'.e($state['description'] ?? '').'" data-comments-open="'.$counts['open'].'" data-comments-resolved="'.$counts['resolved'].'" data-navigation-status="'.e($navigationStatus ?? '').'">'.$title.'</span>',
                        );
                    })
                    ->cloneable()->cloneAction(fn (Action $action): Action => $this->duplicateEquipmentAction($action, $sectionCode))
                    ->extraItemActions([fn (): Action => $this->prototypeCommentAction()])
                    ->addActionLabel(__('Ajouter un équipement'))->collapsible()->live()
                    ->collapseAllAction(CollapseActions::collapse(...))->expandAllAction(CollapseActions::expand(...))
                    ->addAction(fn (Action $action): Action => $action
                        ->authorize(fn (Repeater $component): bool => ! $component->isDisabled() && ! PrototypeRevisions::deleted($component))
                        ->modalHeading(__('Ajouter un équipement — :section', ['section' => $label]))
                        ->modalSubmitActionLabel(__('Ajouter'))
                        ->schema([
                            Select::make('equipment_type_id')->label(__('Type d’équipement'))->options($this->availableEquipmentTypes($types))
                                ->required()->searchable()
                                ->helperText($types === [] ? __('Aucun type d’équipement disponible.') : __('Choisissez le type pour charger ses rubriques.')),
                        ])
                        ->action(function (array $data, Repeater $component) use ($sectionCode): void {
                            $configuration = $this->configurations[$data['equipment_type_id']] ?? null;
                            if (! $configuration || $configuration['section_code'] !== $sectionCode) {
                                throw ValidationException::withMessages(['equipment_type_id' => __('Ce type d’équipement est incompatible avec cette section.')]);
                            }
                            $item = [
                                '_tracking_id' => (string) Str::uuid(),
                                'equipment_type_id' => $configuration['id'],
                                'rubrics' => [],
                            ];
                            $key = (string) Str::uuid();
                            $items = $component->getRawState() ?? [];
                            $items[$key] = $item;
                            $component->rawState($items);
                            $component->getChildSchema($key)->fill($item);
                            $component->collapsed(false, shouldMakeComponentCollapsible: false);
                            $component->callAfterStateUpdated();
                            if ($component->shouldPartiallyRenderAfterActionsCalled()) {
                                $component->partiallyRender();
                            }
                        })), customAddAction: true),
            ]);
        }

        return $schema->statePath('data')->columns(1)->components([
            Group::make([
                PrototypeRevisions::collection(Builder::make('sections')->label(__('Sections'))->hiddenLabel(! $showSectionsLabel)->blocks($sections)->blockNumbers(false)
                    ->addBetweenAction(fn (Action $action): Action => $action->hidden())
                    ->collapsible()->collapseAllAction(CollapseActions::collapse(...))->expandAllAction(CollapseActions::expand(...))
                    ->reorderable(false)->minItems(1)->addActionLabel(__('Ajouter une section'))
                    ->afterStateUpdated(fn (Builder $component): Builder => $component->rawState(
                        DocumentSectionType::orderRows($component->getRawState() ?? [], 'type', $this->sectionLabels),
                    )))
                    ->addable(fn (Builder $component): bool => $component->getBlockPickerBlocks() !== []),
            ])->columnSpanFull(),
        ]);
    }

    private function equipmentIdentityField(TextInput $field): TextInput
    {
        $deferred = $this->defersEquipmentIdentity();
        PrototypeRevisions::field($field->required($this->requiresCompleteContent()), neutralText: true, liveComparison: $deferred);

        if ($deferred) {
            $field->live(condition: false)
                ->extraInputAttributes(fn (TextInput $component): array => [
                    'data-document-equipment-field' => $component->getName(),
                    'data-document-equipment-state-path' => $component->getStatePath(),
                ], merge: true);
        }

        return $field;
    }

    protected function defersEquipmentIdentity(): bool
    {
        return false;
    }

    /** La copie possède ses propres identités ; les discussions restent sur l'original. */
    private function duplicateEquipmentAction(Action $action, string $sectionCode): Action
    {
        return $action->label(__('Dupliquer cet équipement'))->tooltip(__('Dupliquer cet équipement'))
            ->icon(Heroicon::Square2Stack)->modalHeading(__('Dupliquer un équipement'))
            ->modalSubmitActionLabel(__('Dupliquer'))
            ->authorize(function (array $arguments, Repeater $component) use ($sectionCode): bool {
                $row = ($component->getRawState() ?? [])[$arguments['item'] ?? ''] ?? null;

                $type = $this->configurations[$row['equipment_type_id'] ?? ''] ?? null;

                return $row !== null && ($type['section_code'] ?? $type['family'] ?? null) === $sectionCode && ! $component->isDisabled() && ! PrototypeRevisions::deleted($component)
                    && ! isset($this->revisionDeleted[$row['_tracking_id'] ?? '']);
            })
            ->schema([
                TextInput::make('tag')->label(__('Nouveau tag'))->required($this->requiresCompleteContent())->maxLength(255),
                TextInput::make('description')->label(__('Description'))->maxLength(20000),
            ])
            ->fillForm(fn (array $arguments, Repeater $component): array => [
                'tag' => '', 'description' => ($component->getRawState() ?? [])[$arguments['item']]['description'] ?? '',
            ])
            ->action(function (array $arguments, array $data, Repeater $component) use ($sectionCode): void {
                $this->authorizeEquipmentDuplication();
                $items = $component->getRawState() ?? [];
                $source = $items[$arguments['item']] ?? null;
                abort_unless($source && ! PrototypeRevisions::deleted($component) && ! isset($this->revisionDeleted[$source['_tracking_id'] ?? '']), 403);
                $tag = trim($data['tag'] ?? '');
                $description = $data['description'] ?? '';
                $normalizedTag = EquipmentTag::key($sectionCode, $tag, $description);
                foreach ($this->data['sections'] ?? [] as $section) {
                    if (isset($this->revisionDeleted[$section['data']['_tracking_id'] ?? ''])) {
                        continue;
                    }
                    foreach ($section['data']['equipments'] ?? [] as $row) {
                        if ($normalizedTag !== null && ! isset($this->revisionDeleted[$row['_tracking_id']])
                            && EquipmentTag::key($section['type'], $row['tag'] ?? null, $row['description'] ?? null) === $normalizedTag) {
                            $message = EquipmentTag::label($sectionCode, $tag, $description) === $tag
                                ? __('Ce tag est déjà utilisé.')
                                : __('Cette combinaison de tag et de description est déjà utilisée.');
                            throw ValidationException::withMessages(['tag' => $message]);
                        }
                    }
                }
                $ids = [];
                $copy = $this->copyEquipmentState($source, $ids);
                $copy['tag'] = $tag;
                $copy['description'] = $description;
                $this->rememberEquipmentCopy($ids);
                $key = (string) Str::uuid();
                $items[$key] = $copy;
                $component->rawState($items);
                $component->getChildSchema($key)->fill($copy);
                $component->collapsed(false, shouldMakeComponentCollapsible: false);
                $component->callAfterStateUpdated();
                if ($component->shouldPartiallyRenderAfterActionsCalled()) {
                    $component->partiallyRender();
                }
            });
    }

    /** Les lignes supprimées ne deviennent pas du contenu actif dans la copie. */
    private function copyEquipmentState(array $state, array &$ids): array
    {
        $state = NormalizeListInput::clean($state);
        if (isset($state['_tracking_id'])) {
            $original = $state['_tracking_id'];
            $state['_tracking_id'] = (string) Str::uuid();
            $ids[$state['_tracking_id']] = $original;
        }
        foreach ($state as $key => $value) {
            if (! is_array($value)) {
                continue;
            }
            if (in_array($key, ['rubrics', 'items', 'children', 'alarms'], true)) {
                $rows = [];
                foreach ($value as $row) {
                    $id = $row['_tracking_id'] ?? $row['data']['_tracking_id'] ?? '';
                    if (! isset($this->revisionDeleted[$id])) {
                        $rows[(string) Str::uuid()] = $this->copyEquipmentState($row, $ids);
                    }
                }
                $state[$key] = $rows;
            } else {
                $state[$key] = $this->copyEquipmentState($value, $ids);
            }
        }

        return $state;
    }

    protected function authorizeEquipmentDuplication(): void {}

    /** Point d'adaptation des snapshots pour le constructeur persistant. */
    protected function rememberEquipmentCopy(array $ids): void {}

    /** @return array<int, int> */
    protected function rubricCataloguePositions(): array
    {
        return $this->rubricPositions ??= Rubric::cataloguePositions();
    }

    /** La sélection et les schémas viennent du catalogue, jamais de constantes du document. */
    private function rubrics(string $sectionCode): Builder
    {
        return PrototypeRevisions::collection(CatalogueRubricBuilder::make('rubrics')
            ->extraAttributes(['data-document-rubric-picker' => ''])
            ->cataloguePositions($this->rubricCataloguePositions(...))
            ->hiddenLabel()->blocks(function (Get $get) use ($sectionCode): array {
                $configuration = $this->configurationForEquipment($get('_tracking_id') ?? '', $get('equipment_type_id'));
                if (! $configuration) {
                    return [];
                }

                return array_map(function (array $definition) use ($sectionCode): Block {
                    $directText = $definition['id'] === EquipmentText::ID;
                    $alarmEditor = in_array('alarms', array_column($definition['groups'], 'item_format'), true);
                    $editorSchema = function () use ($definition, $sectionCode, $directText, $alarmEditor): array {
                        $compiled = app(CompileRubricDefinition::class)->handle($definition);
                        $fields = [
                            ...($directText ? [] : $this->rubricAliasField((int) $definition['id'], $sectionCode)),
                            ...app(RubricFormGenerator::class)->generate($compiled, $this->decorateRubric(...), retainedItems: true),
                        ];

                        return [
                            PrototypeRevisions::identity(),
                            Hidden::make('rubric_id')->default($definition['id']),
                            ...($alarmEditor ? [Group::make($fields)->extraAttributes(['class' => 'document-alarm-editor'])->columnSpanFull()] : $fields),
                        ];
                    };

                    $block = Block::make('rubric_'.$definition['id'])
                        ->label(fn (?array $state): HtmlString => $this->rubricLabel($state, $directText
                            ? __(EquipmentText::LABEL)
                            : $this->currentRubricLabel((int) $definition['id'], $definition['label'])))
                        ->maxItems(PrototypeRevisions::blockLimit(...))
                        ->meta('alarm_editor', $alarmEditor)
                        ->preview($this->rubricPreviewView());

                    return $this->defersRubricEditorSchemas()
                        ? $block->meta('editor_schema', $editorSchema)
                        : $block->schema($editorSchema());
                }, $configuration['rubrics']);
            })->blockPreviews()->blockNumbers(false)->reorderable(false)->live()->collapsible()
            ->extraItemActions($this->rubricHeaderActions())
            ->addBetweenAction(fn (Action $action): Action => $action->hidden())
            ->collapseAllAction(CollapseActions::collapse(...))->expandAllAction(CollapseActions::expand(...))
            ->addActionLabel(__('Ajouter une rubrique'))->columnSpanFull()
            ->afterStateUpdated(fn (CatalogueRubricBuilder $component) => $component->sortStateByCatalogue()));
    }

    protected function defersRubricEditorSchemas(): bool
    {
        return false;
    }

    protected function rubricHeaderActions(): array
    {
        return [fn (): Action => $this->prototypeCommentAction()];
    }

    /** Aucune persistance documentaire ; seules les validations techniques existantes sont exécutées. */
    public function validateDocument(): void
    {
        $this->protectRevisionDeletions();
        $this->form->getState();
        Notification::make()->title(__('Formulaire valide'))->body('Contenu vérifié en mémoire. Aucun document enregistré.')->success()->send();
    }

    /** Métadonnées de lecture pour les aperçus, issues uniquement du catalogue verrouillé. */
    public function rubricDefinition(int $id, ?string $trackingId = null): array
    {
        foreach ($this->configurations as $configuration) {
            foreach ($configuration['rubrics'] as $definition) {
                if ($definition['id'] === $id) {
                    return $definition;
                }
            }
        }

        return [];
    }

    protected function requiresCompleteContent(): bool
    {
        return true;
    }

    protected function canAddSection(string $sectionCode): bool
    {
        return true;
    }

    protected function availableEquipmentTypes(array $types): array
    {
        return $types;
    }

    protected function configurationForEquipment(string $id, int|string|null $source): ?array
    {
        return $this->configurations[$source] ?? null;
    }

    protected function decorateRubric(Component $component): Component
    {
        return PrototypeRevisions::decorate($component);
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('resetDemo')->label(__('Recharger l’exemple'))->requiresConfirmation()
            ->action(function (): void {
                $this->commentThreads = [];
                $this->commentTarget = null;
                $this->cancelCommentEdit();
                $this->dispatch('close-modal', id: 'document-comments');
                $this->loadRevisionExample();
            })];
    }

    protected function currentRubricLabel(int $id, string $label): string
    {
        return $label;
    }

    protected function rubricAliasField(int $id, string $section): array
    {
        return [];
    }

    private function rubricLabel(?array $state, string $label): HtmlString
    {
        if ($state === null) {
            return new HtmlString(e($label));
        }

        $label = $state['display_name'] ?? $label;
        $status = PrototypeRevisions::lineStatus($this, $state, $label,
            deleted: PrototypeRevisions::deletedId($this, $state['_tracking_id'] ?? ''));

        if ($status === null) {
            return new HtmlString(e($label));
        }

        return new HtmlString(view('filament.pages.partials.rubric-revision-title', [
            'title' => $label, 'status' => $status, 'tooltip' => PrototypeRevisions::badgeTooltip($this, $state, $status),
        ])->render());
    }

    protected function rubricPreviewView(): string
    {
        return 'filament.pages.partials.configured-rubric-preview';
    }

    protected function exampleListItems(array $group): array
    {
        return [[
            'text' => match ($group['key']) {
                'abrir' => 'Autorisation d’ouverture et mode automatique actif',
                'cerrar' => 'Demande de fermeture ou arrêt de sécurité',
                default => 'Absence de défaut local et autorisation de sécurité',
            },
            'show_bullet' => true,
            'children' => [],
        ]];
    }

    /** Un état initial par groupe permet de saisir directement le format configuré. */
    private function initialRubrics(array $definitions, bool $example = false): array
    {
        return array_map(function (array $definition) use ($example): array {
            $content = [];
            foreach ($definition['groups'] as $group) {
                $values = [];
                if ($example) {
                    $values = match ($group['item_format']) {
                        'alarms' => ['unit' => '%', 'alarms' => [['code' => 'AH', 'value' => 100, 'delay' => 20], ['code' => 'AL', 'value' => 15, 'delay' => null]]],
                        'parameters', 'timers' => ['items' => [['value' => '10 s', 'description' => __('Durée de démonstration')]]],
                        default => $group['allowed_blocks'][0] === 'paragraph'
                            ? ['text' => 'Fonctionnement de la valve XV-101.']
                            : ['items' => $this->exampleListItems($group)],
                    };
                }
                $content[$group['key']] = [['type' => $group['allowed_blocks'][0], 'data' => $values]];
            }

            return ['type' => 'rubric_'.$definition['id'], 'data' => ['rubric_id' => $definition['id'], 'content' => $content]];
        }, $definitions);
    }

    private function example(): array
    {
        $configuration = collect($this->configurations)->firstWhere('code', 'VALVE_DEMO');
        $sectionCode = $configuration['section_code'] ?? array_key_first($this->sectionLabels);
        if (! isset($this->sectionLabels[$sectionCode])) {
            return ['sections' => []];
        }
        $equipment = $configuration ? [[
            'tag' => 'XV-101', 'description' => 'Valve simple — arrivée d’eau',
            'equipment_type_id' => $configuration['id'],
            'rubrics' => $this->initialRubrics($configuration['rubrics'], true),
        ]] : [];

        return ['sections' => [['type' => $sectionCode, 'data' => ['equipments' => $equipment]]]];
    }
}
