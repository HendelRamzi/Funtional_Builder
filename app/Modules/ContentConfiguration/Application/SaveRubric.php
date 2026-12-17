<?php

namespace App\Modules\ContentConfiguration\Application;

use App\Modules\ContentConfiguration\Domain\SectionScope;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Enregistre ensemble la structure et ses restrictions, sans état intermédiaire visible. */
final class SaveRubric
{
    public function __construct(private CompileRubricDefinition $compiler) {}

    /** @param array<string, mixed> $input */
    public function handle(array $input, ?Rubric $rubric = null): Rubric
    {
        $data = Validator::make($input, [
            'label' => ['required', 'string', 'max:255'],
            'definition' => ['required', 'array:groups'],
            'section_scope' => ['required', Rule::enum(SectionScope::class)],
            'sections' => ['exclude_unless:section_scope,restricted', 'required', 'array', 'min:1'],
            'sections.*' => ['required', 'string', 'distinct', Rule::exists(DocumentSectionType::class, 'code')],
        ])->validate();
        $definition = $this->compiler->handle([
            'label' => $data['label'],
            'groups' => $data['definition']['groups'] ?? [],
        ]);
        $sections = $data['section_scope'] === SectionScope::Restricted->value ? array_values($data['sections']) : [];

        return DB::transaction(function () use ($data, $definition, $sections, $rubric): Rubric {
            $stored = $rubric?->exists
                ? Rubric::query()->lockForUpdate()->findOrFail($rubric->getKey())
                : new Rubric;

            if ($stored->exists && $data['section_scope'] === SectionScope::Restricted->value
                && $stored->equipments()->whereNotIn('section_code', $sections)->exists()) {
                throw ValidationException::withMessages(['sections' => __('La restriction exclut un équipement déjà associé.')]);
            }

            // L'identité est créée avant ses sections ; la transaction masque cette étape.
            if (! $stored->exists) {
                $stored->fill([
                    'label' => $definition->label,
                    'definition' => ['groups' => $definition->groups],
                ])->save();
            }
            $stored->sections()->delete();
            foreach ($sections as $sectionCode) {
                $stored->sections()->create(['section_code' => $sectionCode]);
            }
            $stored->unsetRelation('sections');
            $stored->fill([
                'label' => $definition->label,
                'definition' => ['groups' => $definition->groups], 'section_scope' => $data['section_scope'],
            ])->save();

            return $stored->load('sections');
        }, 3);
    }
}
