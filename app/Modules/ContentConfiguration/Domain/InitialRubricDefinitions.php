<?php

namespace App\Modules\ContentConfiguration\Domain;

/** Catalogue initial de configuration ; ne contient aucune donnée d'équipement réel. */
final class InitialRubricDefinitions
{
    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return [
            $this->rubric('Condiciones marcha-paro', [
                $this->group('marcha', 'Marcha (AND)', BlockType::NestedList),
                $this->group('paro', 'Paro (OR)', BlockType::NestedList),
            ], EquipmentFamily::Motor),
            $this->rubric('Condiciones abrir-cerrar', [
                $this->group('abrir', 'Abrir (AND)', BlockType::NestedList),
                $this->group('cerrar', 'Cerrar (OR)', BlockType::NestedList),
            ], EquipmentFamily::Valve),
            $this->rubric('Enclavamientos', [
                $this->group('body', null, BlockType::NestedList),
            ]),
            $this->rubric('Control', [$this->group('body', null, BlockType::Paragraph)]),
            $this->rubric('Alarmas', [$this->group('body', null, BlockType::BulletList, 'alarms')]),
            $this->rubric('Parámetros', [$this->group('body', null, BlockType::BulletList, 'parameters')]),
            $this->rubric('Timers', [$this->group('body', null, BlockType::BulletList, 'timers')]),
        ];
    }

    /** @return array<string, mixed> */
    private function group(string $key, ?string $label, BlockType $type, string $itemFormat = 'text'): array
    {
        return [
            'key' => $key, 'label' => $label, 'allowed_blocks' => [$type->value],
            'item_format' => $itemFormat, 'required' => true, 'max_depth' => 2, 'max_text_length' => 2000,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $groups
     * @return array<string, mixed>
     */
    private function rubric(string $label, array $groups, ?EquipmentFamily $family = null): array
    {
        $rubric = [
            'label' => $label,
            'family_scope' => $family ? FamilyScope::Restricted->value : FamilyScope::All->value,
            'definition' => ['groups' => $groups],
        ];
        if ($family) {
            $rubric['families'] = [$family->value];
        }

        return $rubric;
    }
}
