<?php

namespace App\Modules\ContentConfiguration\Application;

use App\Modules\ContentConfiguration\Domain\BlockRegistry;
use App\Modules\ContentConfiguration\Domain\RubricDefinition;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Valide la configuration avant de fabriquer le moindre champ dynamique. */
final class CompileRubricDefinition
{
    public function __construct(private BlockRegistry $blocks) {}

    /** @param array<string, mixed> $input */
    public function handle(array $input): RubricDefinition
    {
        $data = Validator::make($input, [
            'id' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'label' => ['required', 'string', 'max:255'],
            'groups' => ['required', 'array', 'min:1'],
            'groups.*' => ['array:key,label,allowed_blocks,required,optional,max_depth,max_text_length,item_format'],
            'groups.*.key' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct'],
            'groups.*.label' => ['sometimes', 'nullable', 'string', 'max:255'],
            'groups.*.allowed_blocks' => ['required', 'array', 'size:1'],
            'groups.*.allowed_blocks.*' => ['required', 'string', Rule::in(array_keys($this->blocks->options()))],
            'groups.*.item_format' => ['sometimes', Rule::in(['text', 'alarms', 'parameters', 'timers'])],
            'groups.*.required' => ['sometimes', 'boolean'],
            'groups.*.optional' => ['sometimes', 'boolean'],
            'groups.*.max_depth' => ['sometimes', 'integer', 'min:1', 'max:'.BlockRegistry::MAX_LIST_DEPTH],
            'groups.*.max_text_length' => ['sometimes', 'integer', 'min:1', 'max:10000'],
        ])->validate();

        // Les formats métier structurent les entrées d'une liste simple uniquement.
        foreach ($data['groups'] as $index => $group) {
            if (($group['item_format'] ?? 'text') !== 'text' && $group['allowed_blocks'] !== ['bullet_list']) {
                throw ValidationException::withMessages([
                    'groups.'.$index.'.item_format' => 'Ce format de saisie nécessite une liste simple uniquement.',
                ]);
            }
        }

        $groups = array_map(fn (array $group): array => [
            'key' => $group['key'], 'label' => filled($group['label'] ?? null) ? trim($group['label']) : null,
            'allowed_blocks' => array_values(array_unique($group['allowed_blocks'])),
            'item_format' => $group['item_format'] ?? 'text',
            'required' => empty($group['optional']) && (bool) ($group['required'] ?? true),
            ...(empty($group['optional']) ? [] : ['optional' => true]),
            'max_depth' => (int) ($group['max_depth'] ?? 2),
            'max_text_length' => (int) ($group['max_text_length'] ?? 2000),
        ], array_values($data['groups']));

        return new RubricDefinition($data['label'], $groups, isset($data['id']) ? (int) $data['id'] : null);
    }
}
