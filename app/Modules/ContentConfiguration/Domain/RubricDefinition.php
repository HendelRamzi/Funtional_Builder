<?php

namespace App\Modules\ContentConfiguration\Domain;

/** Définition transportable, indépendante des modèles documentaires et de Filament. */
final readonly class RubricDefinition
{
    /**
     * @param  array<array{key: string, label: string, allowed_blocks: array<string>, required: bool, max_depth: int, max_text_length: int}>  $groups
     */
    public function __construct(public string $code, public string $label, public array $groups) {}

    /** @return array{code: string, label: string, groups: array} */
    public function toArray(): array
    {
        return ['code' => $this->code, 'label' => $this->label, 'groups' => $this->groups];
    }
}
