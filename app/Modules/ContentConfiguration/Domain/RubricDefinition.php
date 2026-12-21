<?php

namespace App\Modules\ContentConfiguration\Domain;

/** Définition transportable, indépendante des modèles documentaires et de Filament. */
final readonly class RubricDefinition
{
    /**
     * @param  list<array{key: string, label: ?string, allowed_blocks: array{string}, item_format: string, required: bool, optional?: bool, max_depth: int, max_text_length: int}>  $groups
     */
    public function __construct(public string $label, public array $groups, public ?int $id = null) {}

    /** @return array{id: ?int, label: string, groups: array} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'label' => $this->label, 'groups' => $this->groups];
    }
}
