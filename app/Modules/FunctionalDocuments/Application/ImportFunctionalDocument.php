<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Models\User;
use App\Modules\ContentConfiguration\Application\GetEquipmentConfigurations;
use App\Modules\FunctionalDocuments\Domain\EquipmentTag;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ImportFunctionalDocument
{
    public function __construct(
        private CreateFunctionalDocument $create,
        private SaveRevision $save,
        private GetEquipmentConfigurations $configurations,
    ) {}

    public function handle(User $user, int $projectId, string $title, string $key, array $state, array $selectedTypes, ?RevisionValidationReport $report = null): FunctionalDocument
    {
        $project = Project::findOrFail($projectId);
        Gate::forUser($user)->authorize('createForProject', [FunctionalDocument::class, $project]);

        try {
            return DB::transaction(function () use ($user, $projectId, $title, $key, $state, $selectedTypes, $report): FunctionalDocument {
                if ($existing = $this->existing($user, $projectId, $key)) {
                    return $existing;
                }
                $state = $this->assignTypes($state, $selectedTypes);
                $document = $this->create->handle($user, $projectId, $title);
                $document->word_import_key = $key;
                $document->save();
                $this->save->handle($document->draft()->firstOrFail(), $user, 0, $state, [], report: $report);

                return $document;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            // Deux validations du même aperçu peuvent se chevaucher.
            return $this->existing($user, $projectId, $key) ?? throw $exception;
        }
    }

    public function missingTypes(array $state): array
    {
        $catalogue = null;
        $missing = [];
        foreach ($state['sections'] as $section) {
            foreach ($section['data']['equipments'] as $equipment) {
                if (filled($equipment['equipment_type_id'])) {
                    continue;
                }

                $catalogue ??= collect($this->configurations->all())->groupBy('section_code');
                $rubrics = array_column(array_column($equipment['rubrics'], 'data'), 'rubric_id');
                $missing[$equipment['_tracking_id']] = [
                    'tag' => EquipmentTag::label($section['type'], $equipment['tag'], $equipment['description'] ?? null),
                    'options' => $catalogue->get($section['type'], collect())
                        ->filter(fn (array $type): bool => array_diff($rubrics, array_column($type['rubrics'], 'id')) === [])
                        ->pluck('label', 'id')->all(),
                ];
            }
        }

        return $missing;
    }

    public function assignTypes(array $state, array $selected): array
    {
        $missing = $this->missingTypes($state);
        $hasEquipment = false;
        foreach ($state['sections'] as &$section) {
            foreach ($section['data']['equipments'] as &$equipment) {
                $hasEquipment = true;
                $id = $equipment['_tracking_id'];
                if (isset($missing[$id])) {
                    $type = $selected[$id] ?? null;
                    if ((! is_int($type) && ! is_string($type)) || ! isset($missing[$id]['options'][$type])) {
                        throw ValidationException::withMessages([
                            'types.'.$id => __('Choisissez un type compatible pour :tag.', ['tag' => $missing[$id]['tag']]),
                        ]);
                    }
                    $equipment['equipment_type_id'] = (int) $type;
                }
            }
            unset($equipment);
        }
        unset($section);

        if (! $hasEquipment) {
            throw ValidationException::withMessages(['document' => __('Le document Word doit contenir au moins un équipement reconnu.')]);
        }

        return $state;
    }

    private function existing(User $user, int $projectId, string $key): ?FunctionalDocument
    {
        $existing = FunctionalDocument::where('word_import_key', $key)->first();
        if ($existing !== null) {
            abort_unless($existing->created_by === $user->id && $existing->project_id === $projectId, 403);
        }

        return $existing;
    }
}
