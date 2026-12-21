<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Models\User;
use App\Modules\ContentConfiguration\Domain\EquipmentText;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ImportWordRevision
{
    public function __construct(
        private RevisionStore $store,
        private RevisionContent $content,
        private RevisionWorkflow $workflow,
        private SaveRevision $save,
        private ImportFunctionalDocument $wordImport,
        private MergeWordRevision $merge,
    ) {}

    public function available(User $actor, FunctionalDocument $document): bool
    {
        $gate = Gate::forUser($actor);
        $draft = $document->draft;

        return $draft === null
            ? $actor->can('revisions.update') && $gate->allows('startRevision', $document)
            : $gate->allows('update', $draft);
    }

    public function snapshot(User $actor, FunctionalDocument $document): array
    {
        Gate::forUser($actor)->authorize('view', $document);
        if ($document->draft?->status === 'submitted') {
            throw ValidationException::withMessages(['import' => __('La révision est en attente de publication. Elle est en lecture seule.')]);
        }
        abort_unless($this->available($actor, $document), 403);
        if (! $document->draft && ! $document->current_published_revision_id && $document->revisions()->exists()) {
            throw ValidationException::withMessages(['import' => __('Le fonctionnel doit avoir une révision publiée avant de démarrer une nouvelle révision.')]);
        }

        return [
            'draft' => $document->draft?->id,
            'version' => $document->draft?->save_version,
            'reference' => $document->draft?->base_revision_id,
            'published' => $document->current_published_revision_id,
        ];
    }

    public function preview(User $actor, FunctionalDocument $document, array $expected, array $word, bool $complete, array $matches = [], array $choices = [], array $deletionProtection = []): array
    {
        if ($this->snapshot($actor, $document) !== $expected) {
            throw ValidationException::withMessages(['import' => __('Le fonctionnel a changé depuis le début de l’import. Relancez l’analyse du Word.')]);
        }
        if (! collect($word['sections'])->contains(fn (array $section): bool => $section['data']['equipments'] !== [])) {
            throw ValidationException::withMessages(['import' => __('Le document Word doit contenir au moins un équipement reconnu.')]);
        }

        $draft = $document->draft;
        $reference = $document->currentPublishedRevision;
        $empty = ['sections' => []];
        $published = $reference ? $this->store->read($reference, false)->toArray() : $empty;
        $base = $draft ? $this->store->reference($draft) : $published;
        $current = $draft ? $this->store->read($draft)->toArray() : $published;
        $currentNodes = $this->content->index($current);
        $deleted = array_filter($currentNodes, fn (array $row): bool => $row['deleted_individually'] ?? false);
        $optionalGroups = [];
        foreach ($currentNodes as $id => $node) {
            foreach ($node['definition']['groups'] ?? [] as $group) {
                if ($group['optional'] ?? false) {
                    $optionalGroups[$id][$group['key']] = true;
                }
            }
        }
        $rubrics = Rubric::query()->get(['id', 'label', 'definition'])->mapWithKeys(fn (Rubric $rubric): array => [
            $rubric->id => ['label' => $rubric->label, 'groups' => array_column($rubric->definition['groups'] ?? [], 'label', 'key')],
        ])->all();
        $rubrics[EquipmentText::ID] = ['label' => __(EquipmentText::LABEL), 'groups' => [EquipmentText::GROUP => __('Texte')]];
        $sections = DocumentSectionType::options();
        $this->merge->withLabels($sections, $rubrics, $optionalGroups);

        $plan = $this->merge->plan(
            $this->content->formState($base), $this->content->formState($current), $word,
            $deleted, $complete, $matches, $choices, $deletionProtection,
        );

        $plan['state']['sections'] = DocumentSectionType::orderRows($plan['state']['sections'], 'type', $sections);

        return [...$plan, 'types' => $this->wordImport->missingTypes($plan['state']), 'draft' => $draft?->label, 'base' => $draft?->baseRevision?->label ?? $reference?->label];
    }

    public function apply(User $actor, int $documentId, array $expected, array $word, bool $complete, array $decisions, string $filename, ?RevisionValidationReport $report = null, array $deletionProtection = []): DocumentRevision
    {
        return DB::transaction(function () use ($actor, $documentId, $expected, $word, $complete, $decisions, $filename, $report, $deletionProtection): DocumentRevision {
            $document = FunctionalDocument::query()->lockForUpdate()->findOrFail($documentId);
            $matches = $decisions['matches'] ?? [];
            $choices = $decisions['choices'] ?? [];
            $plan = $this->preview($actor, $document, $expected, $word, $complete, $matches, $choices, $deletionProtection);
            foreach ($plan['matches'] as $id => $match) {
                if (! isset($matches[$id], $match['options'][$matches[$id]])) {
                    throw ValidationException::withMessages(['import' => __('Confirmez si « :label » est nouveau ou correspond à un équipement existant.', ['label' => $match['label']])]);
                }
            }

            $accepted = [];
            foreach ($plan['changes'] as $id => $change) {
                if ($change['conflict'] && ! in_array($choices[$id] ?? null, ['keep', 'word'], true)) {
                    throw ValidationException::withMessages(['import' => __('Choisissez une valeur pour chaque conflit.')]);
                }
                if (! $change['conflict'] || $choices[$id] === 'word') {
                    $accepted[] = $change;
                }
            }
            if ($accepted === []) {
                throw ValidationException::withMessages(['import' => __('Aucun changement à enregistrer.')]);
            }
            if (in_array('deleted', array_column($accepted, 'operation'), true) && ! ($decisions['confirm_deletions'] ?? false)) {
                throw ValidationException::withMessages(['import' => __('Confirmez les suppressions affichées.')]);
            }

            $state = $this->wordImport->assignTypes($plan['state'], $decisions['types'] ?? []);
            $draft = $document->draft ?? $this->workflow->start($document, $actor);

            return $this->save->handle($draft, $actor, (int) $draft->save_version, $state, $plan['deleted'], report: $report, importedFile: $filename);
        }, 3);
    }
}
