<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\Pages;

use App\Filament\Support\PrototypeRevisions;
use App\Models\User;
use App\Modules\ContentConfiguration\Application\GetEquipmentConfigurations;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\FunctionalDocuments\Application\DocumentComments;
use App\Modules\FunctionalDocuments\Application\ExportRevisionToWord;
use App\Modules\FunctionalDocuments\Application\RevisionBadgeActivity;
use App\Modules\FunctionalDocuments\Application\RevisionContent;
use App\Modules\FunctionalDocuments\Application\RevisionStore;
use App\Modules\FunctionalDocuments\Application\RevisionValidationReport;
use App\Modules\FunctionalDocuments\Application\RevisionWorkflow;
use App\Modules\FunctionalDocuments\Application\SaveRevision;
use App\Modules\FunctionalDocuments\Application\WordImportRubricAliases;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use App\Modules\FunctionalDocuments\Presentation\Filament\Concerns\ComposesDocument;
use App\Modules\FunctionalDocuments\Presentation\Filament\Resources\FunctionalDocuments\FunctionalDocumentResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Page métier persistante ; le prototype reste un autre point d'entrée. */
class ComposeFunctionalDocument extends Page
{
    use ComposesDocument {
        form as protected composerForm;
        prototypeCommentAction as protected baseCommentAction;
        rubricHeaderActions as protected baseRubricHeaderActions;
        rubricDefinition as protected catalogueRubricDefinition;
    }
    use InteractsWithRecord;

    protected static string $resource = FunctionalDocumentResource::class;

    protected string $view = 'filament.pages.document-composer';

    protected Width|string|null $maxContentWidth = Width::Full;

    #[Locked]
    public int $revisionId;

    #[Locked]
    public int $savedVersion = 0;

    #[Locked]
    public bool $canEdit = false;

    #[Locked]
    public array $frozenTypes = [];

    #[Locked]
    public array $frozenRubrics = [];

    /** Provenance des copies, fixée par une action serveur. */
    #[Locked]
    public array $equipmentCopies = [];

    #[Locked]
    public string $savedFingerprint = '';

    #[Locked]
    public array $savedTargets = [];

    #[Locked]
    public array $catalogueTypeIds = [];

    #[Locked]
    public array $rubricLabels = [];

    #[Locked]
    public array $savedRubricNames = [];

    /** @var array<string, string> */
    #[Locked]
    public array $activeSections = [];

    #[Locked]
    public array $validationErrors = [];

    #[Locked]
    public array $validationWarnings = [];

    protected ?array $badgeActivity = null;

    private ?DocumentRevision $resolvedRevision = null;

    public function mount(int|string $record, ?int $revision = null): void
    {
        $this->record = $this->resolveRecord($record);
        $revision ??= request()->filled('revision') ? request()->integer('revision') : null;
        Gate::authorize('view', $this->record);
        $draft = $revision !== null ? $this->record->revisions()->findOrFail($revision) : ($this->record->draft()->first() ?? $this->record->currentPublishedRevision);
        abort_unless($draft, 404);
        $this->revisionId = $draft->id;
        $this->loadSavedContent($draft);
    }

    public function hydrate(): void
    {
        if (! $this->canEdit) {
            return;
        }

        $revision = $this->draft();
        if ($revision->status === 'draft' && auth()->user()->can('update', $revision)) {
            return;
        }

        $this->loadSavedContent($revision);
        $action = $this->getMountedAction();
        if ($action !== null && ! $this->isMountedActionAvailable($action)) {
            $this->unmountAction(cancelParentActions: true);
        }
    }

    public function updatingData(): void
    {
        abort_unless($this->canEdit, 403);
    }

    private function draft(): DocumentRevision
    {
        return $this->resolvedRevision ??= $this->authorizeRevision(
            $this->getRecord()->revisions()->whereKey($this->revisionId)->firstOrFail(),
        );
    }

    private function authorizeRevision(DocumentRevision $revision): DocumentRevision
    {
        $revision->setRelation('document', $this->getRecord());
        Gate::authorize('view', $revision);

        return $revision;
    }

    #[Exposed]
    public function mountAction(string $name, array $arguments = [], array $context = []): mixed
    {
        $component = $context['schemaComponent'] ?? '';
        if (is_string($component) && ((in_array($name, ['add', 'addEquipmentText'], true) && Str::endsWith($component, ['.equipments', '.rubrics']))
            || ($name === 'edit' && Str::endsWith($component, '.rubrics')))) {
            Gate::authorize('update', $this->draft());
            $this->refreshEquipmentCatalogue();
        }

        return parent::mountAction($name, $arguments, $context);
    }

    protected function defersRubricEditorSchemas(): bool
    {
        return true;
    }

    protected function defersEquipmentIdentity(): bool
    {
        return true;
    }

    private function refreshEquipmentCatalogue(): void
    {
        $configurations = app(GetEquipmentConfigurations::class);
        $this->configurations = $this->canEdit ? $configurations->all() : [];
        $this->rubricLabels = Rubric::query()->pluck('label', 'id')->all();
        if ($this->canEdit) {
            $definitions = $configurations->rubricDefinitions($this->configurations, array_column($this->frozenRubrics, 'id'));
            foreach ($this->frozenRubrics as &$rubric) {
                $rubric = $configurations->withNewGroups($rubric, $definitions[$rubric['id']] ?? null);
            }
            unset($rubric);
            foreach ($this->frozenTypes as &$type) {
                $type['rubrics'] = array_map(fn (array $rubric): array => $configurations->withNewGroups(
                    $rubric, $definitions[$rubric['id']] ?? null,
                ), $type['rubrics']);
            }
            unset($type);
        }
        $this->catalogueTypeIds = array_keys($this->configurations);
        foreach ($this->frozenTypes as $type) {
            $this->configurations[$type['id']] ??= $type;
        }
    }

    private function loadSavedContent(DocumentRevision $draft): void
    {
        $this->badgeActivity = null;
        $this->resolvedRevision = $this->authorizeRevision($draft);
        $content = app(RevisionContent::class);
        $store = app(RevisionStore::class);
        $reference = $draft->hasComparisonReference() ? $store->reference($draft) : null;
        $tree = $store->read($draft, reference: $reference)->toArray();
        $nodes = $content->index($tree);
        $this->showRevisionChanges = $draft->hasComparisonReference();
        $this->savedVersion = $draft->save_version;
        $this->canEdit = $draft->status === 'draft' && auth()->user()->can('update', $draft);
        $this->activeSections = DocumentSectionType::options();
        $this->sectionLabels = $this->activeSections + DocumentSectionType::withTrashed()->pluck('label', 'code')->all();
        $this->savedTargets = array_fill_keys(array_keys($nodes), true);
        $this->equipmentCopies = [];
        $this->frozenTypes = [];
        $this->frozenRubrics = [];
        $this->savedRubricNames = [];
        foreach ($tree['sections'] as $section) {
            $this->sectionLabels[$section['family']] ??= $section['label'];
            foreach ($section['equipments'] as $equipment) {
                $this->frozenTypes[$equipment['id']] = $equipment['type'];
                $rubrics = array_column($equipment['type']['rubrics'], null, 'id');
                foreach ($equipment['rubrics'] as $rubric) {
                    $this->frozenRubrics[$rubric['id']] = $rubric['definition'];
                    if (isset($rubric['display_name'])) {
                        $this->savedRubricNames[$rubric['id']] = $rubric['display_name'];
                    }
                    $rubrics[$rubric['definition']['id']] = $rubric['definition'];
                }
                $this->frozenTypes[$equipment['id']]['rubrics'] = array_values($rubrics);
            }
        }
        $this->refreshEquipmentCatalogue();
        $this->revisionDeleted = [];
        $this->form->fill($content->formState($tree, $this->rubricCataloguePositions()));
        $this->revisionReference = $reference === null ? []
            : PrototypeRevisions::reference($content->formState($reference), comparisonOnly: true);
        $deleted = array_filter($nodes, fn (array $node): bool => $node['deleted_individually'] ?? false);
        if ($deleted !== []) {
            $this->revisionDeleted = array_intersect_key(PrototypeRevisions::reference($this->data), $deleted);
        }
        $this->revisionDeletedLocations = PrototypeRevisions::locations($this->data, 'data', $this->revisionDeleted);
        $this->revisionModalSnapshots = [];
        $this->validationErrors = $this->validationWarnings = [];
        $this->savedFingerprint = $this->fingerprint();
        $this->refreshComments();
    }

    public function form(Schema $schema): Schema
    {
        return $this->composerForm($schema, showSectionsLabel: false)->disabled(fn (): bool => ! $this->canEdit);
    }

    #[Unexposed]
    public function revisionBadgeTooltip(array $row, string $status, ?string $field = null): string
    {
        $id = $row['_tracking_id'] ?? '';
        if ($this->canEdit && ! isset($this->savedTargets[$id])) {
            return __('Action non enregistrée');
        }

        $this->badgeActivity ??= app(RevisionBadgeActivity::class)->forRevision($this->draft(), $this->savedVersion);

        return RevisionBadgeActivity::tooltip($this->badgeActivity[$id] ?? [], $row, $status, $field)
            ?? __('Auteur et date indisponibles');
    }

    protected function requiresCompleteContent(): bool
    {
        return false;
    }

    public function getTitle(): string|Htmlable
    {
        $revision = $this->draft();

        return ($revision->metadata_snapshot['title'] ?? $this->getRecord()->title).' — Révision '.$revision->label;
    }

    #[Unexposed]
    public function getHeader(): View
    {
        $revision = $this->draft();
        $document = $this->getRecord();
        $title = $revision->metadata_snapshot['title'] ?? $document->title;
        $projectCode = $revision->metadata_snapshot['project']['code'] ?? null;
        $previousProjectCode = $revision->status === 'published' && $projectCode !== $document->project->code ? $projectCode : null;

        return view('filament.pages.partials.functional-document-header', [
            'title' => $title,
            'breadcrumbs' => filament()->hasBreadcrumbs() ? [...$this->getResourceBreadcrumbs(), $title] : [],
            'revisionLabel' => $revision->label,
            'previousProjectCode' => $previousProjectCode,
            'canEdit' => $this->canEdit,
            'actions' => $this->getCachedHeaderActions(),
        ]);
    }

    protected function canAddSection(string $sectionCode): bool
    {
        return isset($this->activeSections[$sectionCode]);
    }

    protected function availableEquipmentTypes(array $types): array
    {
        return array_intersect_key($types, array_flip($this->catalogueTypeIds));
    }

    protected function configurationForEquipment(string $id, int|string|null $source): ?array
    {
        $current = $this->configurations[$source] ?? null;
        $snapshot = $this->frozenTypes[$id] ?? null;

        if ($snapshot === null) {
            return $current;
        }

        return app(GetEquipmentConfigurations::class)->withNewRubrics($snapshot, $current);
    }

    protected function currentRubricLabel(int $id, string $label): string
    {
        return $this->rubricLabels[$id] ?? $label;
    }

    protected function rubricAliasField(int $id, string $section): array
    {
        return [Select::make('display_name')->label(__('Nom affiché'))
            ->extraFieldWrapperAttributes(['class' => 'document-rubric-display-name'])
            ->placeholder(fn (Get $get): string => $this->rubricLabels[$id]
                ?? $this->frozenRubrics[$get('_tracking_id') ?? '']['label']
                ?? __('Nom du catalogue'))
            ->searchable()
            ->options(function (Get $get) use ($id, $section): array {
                $labels = app(WordImportRubricAliases::class)->labels(auth()->id(), $id, $section);
                $current = $this->savedRubricNames[$get('_tracking_id') ?? ''] ?? null;
                if (filled($current) && is_string($current)) {
                    $labels[$current] ??= $current;
                }

                return $labels;
            })->in(fn (Select $component): array => array_keys($component->getOptions()))];
    }

    public function rubricDefinition(int $id, ?string $trackingId = null): array
    {
        return $this->frozenRubrics[$trackingId ?? ''] ?? $this->catalogueRubricDefinition($id, $trackingId);
    }

    protected function authorizeEquipmentDuplication(): void
    {
        Gate::authorize('update', $this->draft());
    }

    protected function rememberEquipmentCopy(array $ids): void
    {
        foreach ($ids as $new => $source) {
            $this->equipmentCopies[$new] = $this->equipmentCopies[$source] ?? $source;
            if (isset($this->frozenTypes[$source])) {
                $this->frozenTypes[$new] = $this->frozenTypes[$source];
            }
            if (isset($this->frozenRubrics[$source])) {
                $this->frozenRubrics[$new] = $this->frozenRubrics[$source];
            }
            if (isset($this->savedRubricNames[$source])) {
                $this->savedRubricNames[$new] = $this->savedRubricNames[$source];
            }
        }
    }

    protected function decorateRubric(Component $component): Component
    {
        PrototypeRevisions::decorate($component);
        $this->allowIncomplete($component);

        return $component;
    }

    private function allowIncomplete(Component $component): void
    {
        if ($component->getMeta('optional_group')) {
            return;
        }
        if ($component instanceof Field && ! $component->getMeta('conditionally_required')) {
            $component->required(false);
        }
        if ($component instanceof Builder || $component instanceof Repeater) {
            $component->minItems(0);
        }
        foreach ($component->getDefaultChildComponents() as $child) {
            if ($child instanceof Component) {
                $this->allowIncomplete($child);
            }
        }
    }

    public function saveDocument(): void
    {
        abort_unless($this->canEdit, 403);
        $this->protectRevisionDeletions();
        $this->resetValidation();
        $report = new RevisionValidationReport;
        try {
            $revision = app(SaveRevision::class)->handle($this->draft(), auth()->user(), $this->savedVersion, $this->data, $this->revisionDeleted, $this->equipmentCopies, $report);
        } finally {
            $this->validationErrors = $report->errors;
            $this->validationWarnings = [];
        }
        $this->loadSavedContent($revision);
        Notification::make()->title(__('Brouillon enregistré'))->success()->send();
        $this->dispatch('document-saved');
    }

    public function validateDocument(): void
    {
        $this->resetValidation();
        $report = new RevisionValidationReport;
        try {
            app(RevisionContent::class)->fromForm($this->draft(), $this->data, $this->revisionDeleted, auth()->user(), complete: true, copies: $this->equipmentCopies, report: $report);
        } finally {
            $this->validationErrors = $report->errors;
            $this->validationWarnings = $report->warnings;
        }
        Notification::make()->title(__('Contenu complet et valide'))->success()->send();
    }

    public function locateValidationIssue(string $severity, int $index): void
    {
        $this->draft();
        $issue = ($severity === 'warning' ? $this->validationWarnings : $this->validationErrors)[$index] ?? null;
        if (! isset($issue['equipmentKey'])) {
            return;
        }

        $rubric = $issue['rubricKey'] ?? null;
        $openRubric = $rubric !== null && $this->canEdit
            && data_get($this->data, $issue['rubricsPath'].'.'.$rubric) !== null;
        if ($openRubric) {
            $this->mountAction('edit', ['item' => $rubric], ['schemaComponent' => 'form.'.$issue['rubricsPath']]);
        }

        $this->dispatch('document-validation-focus', equipment: $issue['equipmentKey'], target: $issue['target'], modal: $openRubric);
    }

    public function refreshDocumentStatus(): void
    {
        $draft = $this->draft();
        $this->canEdit = $draft->status === 'draft' && auth()->user()->can('update', $draft);
        if ($this->canEdit) {
            $this->refreshEquipmentCatalogue();
        } else {
            $this->rubricLabels = Rubric::query()->pluck('label', 'id')->all();
        }
        $this->activeSections = DocumentSectionType::options();
        $this->sectionLabels = $this->activeSections + DocumentSectionType::withTrashed()->pluck('label', 'code')->all() + $this->sectionLabels;
        $this->refreshComments();
    }

    private function publishRevision(string $comment): void
    {
        $this->assertSaved();
        $revision = app(RevisionWorkflow::class)->publish($this->draft(), auth()->user(), publicationComment: $comment);
        $this->loadSavedContent($revision);
    }

    private function submitPublication(string $comment): void
    {
        $this->assertSaved();
        $revision = $this->draft();
        app(RevisionWorkflow::class)->submit($revision, auth()->user(), $comment);
        $this->loadSavedContent($revision->refresh());
        Notification::make()->title(__('Demande de publication envoyée'))->success()->send();
    }

    public function startRevision(): void
    {
        $revision = app(RevisionWorkflow::class)->start($this->getRecord(), auth()->user());
        $this->revisionId = $revision->id;
        $this->loadSavedContent($revision);
    }

    private function assertSaved(): void
    {
        if ($this->fingerprint() !== $this->savedFingerprint) {
            throw ValidationException::withMessages(['document' => __('Enregistrez vos modifications avant de continuer.')]);
        }
    }

    private function fingerprint(): string
    {
        return hash('sha256', json_encode([$this->data, array_keys($this->revisionDeleted)], JSON_THROW_ON_ERROR));
    }

    private function exportWord(): ?StreamedResponse
    {
        try {
            $this->assertSaved();

            return app(ExportRevisionToWord::class)->download($this->draft(), auth()->user());
        } catch (ValidationException|\UnexpectedValueException $error) {
            Notification::make()->title(__('Export Word impossible'))
                ->body($error instanceof ValidationException ? $error->validator->errors()->first() : $error->getMessage())
                ->warning()->send();

            return null;
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')->label(__('Enregistrer'))->action('saveDocument')->visible(fn (): bool => $this->canEdit),
            Action::make('publish')->label(__('Publier la révision'))->color('gray')->outlined()
                ->schema([$this->publicationCommentField()])
                ->modalSubmitActionLabel(__('Publier'))
                ->action(fn (array $data) => $this->publishRevision($data['publication_comment']))
                ->visible(fn (): bool => $this->canEdit && $this->getRecord()->project->lifecycle === 'development' && auth()->user()->can('publishDevelopment', $this->draft())),
            Action::make('submitPublication')->label(__('Demander la publication'))->color('gray')->outlined()
                ->schema([$this->publicationCommentField()])
                ->modalSubmitActionLabel(__('Envoyer la demande'))
                ->action(fn (array $data) => $this->submitPublication($data['publication_comment']))
                ->visible(fn (): bool => $this->canEdit && $this->getRecord()->project->lifecycle === 'production' && auth()->user()->can('requestPublication', $this->draft())),
            Action::make('startRevision')->label(__('Nouvelle révision'))->icon('heroicon-o-plus')->requiresConfirmation()->action('startRevision')->visible(fn (): bool => ! $this->getRecord()->draft()->exists() && auth()->user()->can('startRevision', $this->getRecord())),
            ActionGroup::make([
                Action::make('history')->label(__('Historique'))->icon('heroicon-o-clock')
                    ->schema([Select::make('revision')->label(__('Révision'))->options(fn (): array => $this->getRecord()->revisions()->orderByDesc('id')->get()->mapWithKeys(fn ($revision) => [$revision->id => 'Révision '.$revision->label.' · '.['draft' => __('Brouillon'), 'submitted' => __('En attente'), 'published' => __('Publiée')][$revision->status]])->all())->required()])
                    ->action(fn (array $data) => $this->redirect(static::getResource()::getUrl('compose', ['record' => $this->record, 'revision' => $data['revision']]))),
                Action::make('metadata')->label(__('Métadonnées'))->icon('heroicon-o-circle-stack')
                    ->url(fn (): string => static::getResource()::getUrl('edit', ['record' => $this->record])),
                Action::make('exportWord')->label(__('Exporter en Word'))->icon('heroicon-o-document-arrow-down')
                    ->action(fn () => $this->exportWord()),
            ])->label(__('Autres actions'))->icon('heroicon-m-ellipsis-vertical')->color('gray')->iconButton(),
        ];
    }

    private function publicationCommentField(): Textarea
    {
        return Textarea::make('publication_comment')
            ->label(__('Motif de publication'))
            ->rows(4)
            ->required()
            ->trim()
            ->maxLength(RevisionWorkflow::PUBLICATION_COMMENT_MAX_LENGTH);
    }

    private function storedTarget(array $target): array
    {
        $equipment = $this->findCommentEquipment($target['equipment']);
        abort_if($equipment === null, 404);
        $equipmentId = $equipment['_tracking_id'];
        $rubricId = $target['rubric'] === null ? null : ($equipment['rubrics'][$target['rubric']]['data']['_tracking_id'] ?? null);
        $exists = isset($this->savedTargets[$rubricId ?? $equipmentId]);
        abort_unless($exists, 422, 'Enregistrez ce bloc avant de le commenter.');

        return [$equipmentId, $rubricId];
    }

    protected function prototypeCommentAction(): Action
    {
        return $this->baseCommentAction()->disabled(function (array $arguments, Builder|Repeater $component): bool {
            $target = $this->commentContext($component, $arguments);
            if ($target === []) {
                return true;
            }
            $equipment = $this->findCommentEquipment($target['equipment']);
            $id = $target['rubric'] === null ? $equipment['_tracking_id'] : ($equipment['rubrics'][$target['rubric']]['data']['_tracking_id'] ?? '');

            return ! isset($this->savedTargets[$id]);
        });
    }

    protected function rubricHeaderActions(): array
    {
        return [
            ...$this->baseRubricHeaderActions(),
            fn (): Action => Action::make('rubricHistory')->label(__('Historique de la rubrique'))->icon('heroicon-o-clock')
                ->iconButton()->color('gray')->slideOver()->modalWidth(Width::Large)
                ->modalSubmitAction(false)->modalCancelActionLabel(__('Fermer'))
                ->disabled(fn (array $arguments, Builder $component): bool => ! isset($this->savedTargets[$this->historyRubricId($component, $arguments)]))
                ->modalContent(function (array $arguments, Builder $component): View {
                    $id = $this->historyRubricId($component, $arguments);
                    abort_unless(isset($this->savedTargets[$id]), 404);

                    return view('filament.pages.partials.rubric-history-panel', [
                        'revisionId' => $this->draft()->id,
                        'rubricId' => $id,
                        'title' => $this->commentContext($component, $arguments)['title'] ?? __('Rubrique'),
                    ]);
                }),
        ];
    }

    private function historyRubricId(Builder $component, array $arguments): string
    {
        return $component->getRawState()[$arguments['item'] ?? '']['data']['_tracking_id'] ?? '';
    }

    public function refreshComments(): void
    {
        $equipmentKeys = [];
        $rubricKeys = [];
        foreach ($this->data['sections'] ?? [] as $section) {
            foreach ($section['data']['equipments'] ?? [] as $key => $equipment) {
                $equipmentKeys[$equipment['_tracking_id']] = $key;
                foreach ($equipment['rubrics'] ?? [] as $rubricKey => $rubric) {
                    $rubricKeys[$rubric['data']['_tracking_id']] = [$key, $rubricKey];
                }
            }
        }
        $this->commentThreads = [];
        $targets = [...array_keys($equipmentKeys), ...array_keys($rubricKeys)];
        if ($targets === []) {
            return;
        }

        $threads = $this->draft()->threads()->whereIn('element_id', $targets)->with('messages.author')->get();
        $resolverIds = $threads->pluck('resolved_by')->filter()->unique();
        $resolverNames = $resolverIds->isEmpty() ? [] : User::whereKey($resolverIds->all())->pluck('name', 'id')->all();
        foreach ($threads as $thread) {
            [$equipment, $rubric] = isset($rubricKeys[$thread->element_id]) ? $rubricKeys[$thread->element_id] : [$equipmentKeys[$thread->element_id] ?? null, null];
            if ($equipment === null) {
                continue;
            }
            $state = $this->findCommentEquipment($equipment);
            $messages = [];
            foreach ($thread->messages as $message) {
                $messages[$message->id] = [
                    'body' => $message->body, 'author' => ['id' => 'user:'.$message->author_id, 'name' => $message->author->name],
                    'created_at' => $message->created_at->toIso8601String(),
                    'edited_at' => $message->edited_at?->toIso8601String(),
                ];
            }
            $this->commentThreads[$thread->id] = [
                'equipment' => $equipment, 'rubric' => $rubric,
                'title' => ($state['tag'] ?? __('Équipement')).($rubric ? ' · '.($this->savedRubricNames[$thread->element_id] ?? $this->currentRubricLabel((int) ($this->frozenRubrics[$thread->element_id]['id'] ?? 0), $this->frozenRubrics[$thread->element_id]['label'] ?? __('Rubrique'))) : ''),
                'resolved' => $thread->resolved_at !== null, 'resolved_by' => $resolverNames[$thread->resolved_by] ?? null, 'messages' => $messages,
            ];
        }
    }

    public function submitComment(): void
    {
        abort_if($this->commentTarget === null, 404);
        [$equipment, $rubric] = $this->storedTarget($this->commentTarget);
        if ($this->replyToComment) {
            $this->selectedCommentThread($this->replyToComment);
        }
        if ($this->editingComment) {
            $this->selectedCommentThread($this->editingComment[0]);
        }
        $this->commentDraft['body'] = trim($this->commentDraft['body'] ?? '');
        $data = $this->commentForm->getState();
        app(DocumentComments::class)->post($this->draft(), auth()->user(), $equipment, $rubric, $data['body'], $this->replyToComment, $this->editingComment);
        $this->commentTarget['filter'] = 'all';
        $this->cancelCommentEdit();
        $this->refreshComments();
    }

    public function deletePrototypeComment(string $threadId, string $messageId): void
    {
        $this->selectedCommentThread($threadId);
        app(DocumentComments::class)->deleteMessage($this->draft(), auth()->user(), $threadId, $messageId);
        $this->cancelCommentEdit();
        $this->refreshComments();
    }

    public function toggleCommentResolution(string $id): void
    {
        $this->selectedCommentThread($id);
        app(DocumentComments::class)->toggleResolution($this->draft(), auth()->user(), $id);
        $this->cancelCommentEdit();
        $this->refreshComments();
    }
}
