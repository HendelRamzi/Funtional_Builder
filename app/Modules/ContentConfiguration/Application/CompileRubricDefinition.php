<?php

namespace App\Modules\ContentConfiguration\Application;

use App\Modules\ContentConfiguration\Domain\BlockRegistry;
use App\Modules\ContentConfiguration\Domain\RubricDefinition;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Valide la configuration avant de fabriquer le moindre champ dynamique. */
final class CompileRubricDefinition
{
    public function __construct(private BlockRegistry $blocks) {}

    /** @param array<string, mixed> $input */
    public function handle(array $input): RubricDefinition
    {
        $data = Validator::make($input, [
            'code' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/'],
            'label' => ['required', 'string', 'max:255'],
            'groups' => ['required', 'array', 'min:1'],
            'groups.*' => ['array:key,label,allowed_blocks,required,max_depth,max_text_length'],
            'groups.*.key' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct'],
            'groups.*.label' => ['required', 'string', 'max:255'],
            'groups.*.allowed_blocks' => ['required', 'array', 'min:1'],
            'groups.*.allowed_blocks.*' => ['required', 'string', Rule::in(array_keys($this->blocks->options()))],
            'groups.*.required' => ['sometimes', 'boolean'],
            'groups.*.max_depth' => ['sometimes', 'integer', 'min:1', 'max:'.BlockRegistry::MAX_LIST_DEPTH],
            'groups.*.max_text_length' => ['sometimes', 'integer', 'min:1', 'max:10000'],
        ])->validate();

        $groups = array_map(fn (array $group): array => [
            'key' => $group['key'], 'label' => $group['label'],
            'allowed_blocks' => array_values(array_unique($group['allowed_blocks'])),
            'required' => (bool) ($group['required'] ?? true),
            'max_depth' => (int) ($group['max_depth'] ?? 2),
            'max_text_length' => (int) ($group['max_text_length'] ?? 2000),
        ], array_values($data['groups']));

        return new RubricDefinition($data['code'], $data['label'], $groups);
    }
}
