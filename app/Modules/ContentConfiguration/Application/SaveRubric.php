<?php

namespace App\Modules\ContentConfiguration\Application;

use App\Modules\ContentConfiguration\Domain\EquipmentFamily;
use App\Modules\ContentConfiguration\Domain\FamilyScope;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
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
            'family_scope' => ['required', Rule::enum(FamilyScope::class)],
            'families' => ['exclude_unless:family_scope,restricted', 'required', 'array', 'min:1'],
            'families.*' => ['required', 'distinct', Rule::enum(EquipmentFamily::class)],
        ])->validate();
        $definition = $this->compiler->handle([
            'label' => $data['label'],
            'groups' => $data['definition']['groups'] ?? [],
        ]);
        $families = $data['family_scope'] === FamilyScope::Restricted->value ? array_values($data['families']) : [];

        return DB::transaction(function () use ($data, $definition, $families, $rubric): Rubric {
            $stored = $rubric?->exists
                ? Rubric::query()->lockForUpdate()->findOrFail($rubric->getKey())
                : new Rubric;

            if ($stored->exists && $data['family_scope'] === FamilyScope::Restricted->value
                && $stored->equipments()->whereNotIn('family_code', $families)->exists()) {
                throw ValidationException::withMessages(['families' => 'La restriction exclut un équipement déjà associé.']);
            }

            // L'identité est créée avant ses familles ; la transaction masque cette étape.
            if (! $stored->exists) {
                $stored->fill([
                    'label' => $definition->label,
                    'definition' => ['groups' => $definition->groups],
                ])->save();
            }
            $stored->families()->delete();
            foreach ($families as $family) {
                $stored->families()->create(['family_code' => $family]);
            }
            $stored->unsetRelation('families');
            $stored->fill([
                'label' => $definition->label,
                'definition' => ['groups' => $definition->groups], 'family_scope' => $data['family_scope'],
            ])->save();

            return $stored->load('families');
        }, 3);
    }
}
