<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Models\User;
use App\Modules\ContentConfiguration\Application\GetEquipmentConfigurations;
use App\Modules\ContentConfiguration\Application\ListGroupContent;
use App\Modules\ContentConfiguration\Application\NormalizeListInput;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\FunctionalDocuments\Domain\DocumentContent;
use App\Modules\FunctionalDocuments\Domain\EquipmentTag;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElement;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentElementVersion;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\RevisionElement;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Conversion et validation à la frontière entre formulaire et document sémantique. */
final class RevisionContent
{
    private array $owners = [];

    private array $parents = [];

    private RevisionValidationReport $validation;

    public function read(DocumentRevision $draft): DocumentContent
    {
        return app(RevisionStore::class)->read($draft);
    }

    /** Les groupes enregistrés gardent leur format et peuvent suivre les options du catalogue. */
    public function fromForm(DocumentRevision $draft, array $state, array $deleted, User $user, bool $complete = false, array $copies = [], ?RevisionValidationReport $report = null): DocumentContent
    {
        $this->validation = $report ?? new RevisionValidationReport;
        $state = NormalizeListInput::clean($state);
        Validator::make($state, [
            'sections' => ['present', 'array'], 'sections.*' => ['array'],
            'sections.*.type' => ['required', 'string'], 'sections.*.data' => ['required', 'array'],
            'sections.*.data.equipments' => ['sometimes', 'array'], 'sections.*.data.equipments.*' => ['array'],
            'sections.*.data.equipments.*.rubrics' => ['sometimes', 'array'],
        ])->validate();
        $ids = $this->incomingIds($state);
        $foreign = DocumentElement::whereIn('id', $ids)->where('functional_document_id', '!=', $draft->functional_document_id)->exists();
        if (! $foreign && $ids !== []) {
            $versions = DocumentElementVersion::whereIn(
                'element_id',
                DocumentElement::select('id')->where('functional_document_id', '!=', $draft->functional_document_id),
            );
            if ($versions->getModel()->getConnection()->getDriverName() === 'mysql') {
                $versions->whereRaw("JSON_OVERLAPS(JSON_EXTRACT(payload, '$**.id'), ?)", [json_encode($ids, JSON_THROW_ON_ERROR)]);
            } else {
                $placeholders = implode(', ', array_fill(0, count($ids), '?'));
                $versions->whereRaw(
                    "EXISTS (SELECT 1 FROM json_tree(document_element_versions.payload) AS line WHERE line.key = 'id' AND line.value IN ($placeholders))",
                    $ids,
                );
            }
            $foreign = $versions->exists();
        }
        $this->ensure(! $foreign, __('Un identifiant appartient à un autre fonctionnel.'));
        $this->owners = DocumentElement::whereIn('id', $ids)->get()->keyBy('id')->all();
        $oldTree = $this->read($draft)->toArray();
        $old = $this->index($oldTree);
        $purged = self::requestedPurges($deleted);
        if ($purged !== []) {
            abort_unless($user->isSuperAdmin(), 403);
            foreach (array_keys($purged) as $id) {
                abort_unless(isset($old[$id]) && ! isset($old[$id]['family']), 403);
            }
        }
        $this->parents = [];
        foreach ($oldTree['sections'] as $section) {
            foreach ($section['equipments'] as $equipment) {
                $this->parents[$equipment['id']] = $section['id'];
                foreach ($equipment['rubrics'] as $rubric) {
                    $this->parents[$rubric['id']] = $equipment['id'];
                }
            }
        }
        $configurations = app(GetEquipmentConfigurations::class);
        $catalogue = $configurations->all();
        $rubricDefinitions = $configurations->rubricDefinitions($catalogue, array_column(array_column($old, 'definition'), 'id'));
        $rubricPositions = Rubric::cataloguePositions();
        $seen = [];
        $sectionLabels = DocumentSectionType::query()->pluck('label', 'code')->all();
        $activeSections = [];
        $tags = [];
        $sections = [];
        foreach ($state['sections'] ?? [] as $sectionKey => $section) {
            $this->validation->context = [];
            $data = $section['data'] ?? [];
            $id = $this->identity($data, $draft, $seen, 'section');
            $code = $section['type'];
            $existing = $old[$id] ?? null;
            $this->ensure($existing === null || ($existing['family'] ?? null) === $code, __('Le type de la section existante ne peut pas être remplacé.'));
            $this->ensure(isset($sectionLabels[$code]) || $existing !== null, __('Cette section est inconnue ou a été retirée du catalogue.'));
            $status = $this->deletion($id, $deleted, $old, $user);
            if (! $status['deleted_at']) {
                $this->ensure(! isset($activeSections[$code]), __('Une seule section active de chaque type est autorisée.'));
                $activeSections[$code] = true;
            }
            $equipments = [];
            foreach ($data['equipments'] ?? [] as $equipmentKey => $item) {
                $tag = trim((string) ($item['tag'] ?? ''));
                $description = (string) ($item['description'] ?? '');
                $equipmentLabel = EquipmentTag::label($code, $tag, $description);
                $equipmentLocation = implode(' · ', array_filter([
                    $sectionLabels[$code] ?? $existing['label'], $tag, Str::limit(Str::squish($description), 100),
                ], fn (string $part): bool => $part !== ''));
                $this->validation->context = ['tag' => $equipmentLabel !== '' ? $equipmentLabel : 'Équipement sans tag'];
                $equipmentId = $this->identity($item, $draft, $seen, 'equipment', 'section_id', $id);
                $equipmentContext = [
                    ...$this->validation->context,
                    'equipmentId' => $equipmentId, 'equipmentKey' => (string) $equipmentKey,
                    'rubricsPath' => "sections.$sectionKey.data.equipments.$equipmentKey.rubrics",
                ];
                $this->validation->context = $equipmentContext;
                $source = (string) ($item['equipment_type_id'] ?? '');
                $copied = $old[$copies[$equipmentId] ?? ''] ?? null;
                $this->ensure($copied === null || isset($copied['type']), __('Origine de copie invalide.'));
                $storedEquipment = $old[$equipmentId] ?? null;
                $currentType = $catalogue[$source] ?? null;
                $type = $storedEquipment['type'] ?? $copied['type'] ?? $currentType;
                $this->ensure($type !== null && (string) $type['id'] === $source, __('Type incompatible avec la section.'));
                // Les placements historiques restent éditables dans leur section d'origine.
                if ($storedEquipment === null) {
                    $placementType = $currentType ?? $type;
                    $this->ensure(($placementType['section_code'] ?? $placementType['family'] ?? null) === $code, __('Type incompatible avec la section.'));
                }
                $equipmentStatus = $this->deletion($equipmentId, $deleted, $old, $user, (bool) $status['deleted_at']);
                $this->validation->check(mb_strlen($tag) <= 255, 'Tag trop long.', 'tag', __('Tag'));
                $this->validation->check(mb_strlen($description) <= 20000, 'Description trop longue.', 'description', __('Description'));
                if (! $equipmentStatus['deleted_at']) {
                    if ($complete) {
                        $this->validation->check($tag !== '', 'Le tag est obligatoire.', 'tag', __('Tag'));
                        if (blank($description)) {
                            $this->validation->warn('Non renseignée (facultatif).', 'description', __('Description'));
                        }
                    }
                    $normalized = EquipmentTag::key($code, $tag, $description);
                    if ($normalized !== null && isset($tags[$normalized])) {
                        $message = $equipmentLabel === $tag ? 'Ce tag est déjà utilisé.' : 'Cette combinaison de tag et de description est déjà utilisée.';
                        $this->validation->context = [
                            ...$equipmentContext, 'equipmentLocation' => $equipmentLocation, 'conflictingEquipment' => $tags[$normalized],
                        ];
                        $this->validation->check(false, $message, 'tag', __('Tag'));
                        $this->validation->context = $equipmentContext;
                    } elseif ($normalized !== null) {
                        $tags[$normalized] = $equipmentLocation;
                    }
                }
                $rubrics = [];
                $origins = [];
                $snapshotRubrics = array_column($type['rubrics'], null, 'id');
                $availableType = $configurations->withNewRubrics($type, $currentType);
                $allowed = array_column($availableType['rubrics'], null, 'id');
                foreach ($item['rubrics'] ?? [] as $rubricKey => $rubric) {
                    $values = $rubric['data'] ?? [];
                    $this->validation->context = $equipmentContext;
                    $rubricId = $this->identity($values, $draft, $seen, 'rubric', 'equipment_id', $equipmentId);
                    $sourceRubric = (string) Str::after($rubric['type'] ?? '', 'rubric_');
                    $copiedRubric = $old[$copies[$rubricId] ?? ''] ?? null;
                    $definition = $old[$rubricId]['definition'] ?? $copiedRubric['definition'] ?? $allowed[$sourceRubric] ?? null;
                    $this->validation->context = [
                        ...$equipmentContext, 'rubric' => $definition['label'] ?? null, 'rubricKey' => (string) $rubricKey,
                    ];
                    $this->ensure($copiedRubric === null || (isset($copiedRubric['definition']) && ($this->parents[$copiedRubric['id']] ?? null) === ($copies[$equipmentId] ?? null)), 'Origine de rubrique incompatible.');
                    $this->ensure($definition !== null && (string) $definition['id'] === $sourceRubric, __('Rubrique non autorisée pour cet équipement.'));
                    $rubricStatus = $this->deletion($rubricId, $deleted, $old, $user, (bool) $equipmentStatus['deleted_at']);
                    if (! $rubricStatus['deleted_at']) {
                        $this->ensure(! isset($origins[$sourceRubric]), __('Une seule occurrence active de la rubrique est autorisée.'));
                        $origins[$sourceRubric] = true;
                    }
                    if (! $rubricStatus['deleted_at']) {
                        $definition = $configurations->withNewGroups($definition, $rubricDefinitions[$sourceRubric] ?? null);
                    }
                    $displayName = $values['display_name'] ?? null;
                    if ($displayName !== null && $displayName !== ($old[$rubricId]['display_name'] ?? $copiedRubric['display_name'] ?? null)) {
                        $this->ensure(is_string($displayName) && isset(app(WordImportRubricAliases::class)->labels($user->id, (int) $sourceRubric, $code)[$displayName]), __('Ce nom ne fait pas partie des alias disponibles pour cette rubrique.'));
                    }
                    $content = $this->groups($values['content'] ?? [], $definition, $deleted, $old, $user, $seen, $complete && ! $rubricStatus['deleted_at'], (bool) $rubricStatus['deleted_at']);
                    $rubrics[] = ['id' => $rubricId, 'source_key' => $sourceRubric, 'definition' => $definition, 'content' => $content,
                        ...($displayName === null ? [] : ['display_name' => $displayName]), ...$rubricStatus];
                }
                $rubrics = $this->orderRubrics($rubrics, $rubricPositions);
                $type['rubrics'] = array_values($snapshotRubrics + array_intersect_key($allowed, $origins));
                $equipments[] = ['id' => $equipmentId, 'source_key' => $source, 'type' => $type, 'tag' => $tag ?: null, 'description' => $description !== '' ? $description : null, 'rubrics' => $rubrics, ...$equipmentStatus];
            }
            // L'ordre alphabétique reste déterministe, y compris en cas de tags provisoirement vides.
            usort($equipments, fn ($a, $b): int => strnatcasecmp($a['tag'] ?? '', $b['tag'] ?? '') ?: strcmp($a['id'], $b['id']));
            $sections[] = ['id' => $id, 'family' => $code, 'label' => $sectionLabels[$code] ?? $existing['label'], 'equipments' => $equipments, ...$status];
        }
        $this->validation->context = [];
        if ($complete) {
            $this->validation->check($activeSections !== [], 'Ajoutez au moins une section active.');
        }
        if ($draft->hasComparisonReference()) {
            $reference = $this->index(RevisionStore::withoutPurged(app(RevisionStore::class)->reference($draft), $purged));
            foreach (array_keys(array_diff_key($old, $seen)) as $id) {
                $this->ensure(! isset($reference[$id]), __('Un élément initial absent doit être supprimé explicitement.'));
            }
        }

        $this->validation->throwIfInvalid();

        return new DocumentContent($sections, metadata: $this->metadata($draft));
    }

    public static function requestedPurges(array $deleted): array
    {
        return array_filter($deleted, fn (mixed $row): bool => is_array($row) && ($row['_permanent_deletion'] ?? false) === true);
    }

    private function metadata(DocumentRevision $draft): array
    {
        return $draft->metadata_snapshot ?? [];
    }

    private function identity(array $row, DocumentRevision $draft, array &$seen, ?string $model = null, ?string $parentColumn = null, ?string $parentId = null): string
    {
        $id = $row['_tracking_id'] ?? '';
        $this->ensure(is_string($id) && Str::isUuid($id) && ! isset($seen[$id]), __('Identifiant invalide ou réutilisé.'));
        $seen[$id] = true;
        if ($model && ($existing = $this->owners[$id] ?? null)) {
            $entry = RevisionElement::where('revision_id', $draft->id)->where('element_id', $id)->first();
            $this->ensure($existing->functional_document_id === $draft->functional_document_id && $existing->kind === $model && ($parentColumn === null || ($entry->parent_element_id ?? $this->parents[$id] ?? $parentId) === $parentId), 'Cet élément appartient à un autre parent ou fonctionnel.');
        }

        return $id;
    }

    private function incomingIds(array $state): array
    {
        $ids = isset($state['_tracking_id']) && is_string($state['_tracking_id']) ? [$state['_tracking_id']] : [];
        foreach ($state as $value) {
            if (is_array($value)) {
                $ids = [...$ids, ...$this->incomingIds($value)];
            }
        }

        return $ids;
    }

    private function deletion(string $id, array $deleted, array $old, User $user, bool $parent = false): array
    {
        $own = isset($deleted[$id]);
        $date = $own || $parent ? ($old[$id]['deleted_at'] ?? now()->toIso8601String()) : null;

        return ['deleted_individually' => $own, 'deleted_at' => $date, 'deleted_by' => $date ? ($old[$id]['deleted_by'] ?? $user->id) : null];
    }

    /** Ne stocke que les valeurs reconnues par le format configuré. */
    private function groups(array $content, array $definition, array $deleted, array $old, User $user, array &$seen, bool $complete, bool $parentDeleted): array
    {
        $result = [];
        $keys = array_column($definition['groups'], 'key');
        $this->ensure(array_diff(array_keys($content), $keys) === [], __('Groupe de contenu inconnu.'));
        foreach ($definition['groups'] as $group) {
            $blocks = array_values($content[$group['key']] ?? []);
            $this->ensure(count($blocks) <= 1, __('La structure du groupe doit être respectée.'));
            $paragraph = $group['allowed_blocks'][0] === 'paragraph';
            $optional = $group['optional'] ?? false;
            if ($complete && ! $group['required'] && ! $optional
                && ($paragraph ? blank($blocks[0]['data']['text'] ?? null) : ! ListGroupContent::hasContent($blocks, $deleted))) {
                $row = $paragraph ? ($blocks[0]['data']['_tracking_id'] ?? null) : null;
                $this->validation->warn('Non renseigné (facultatif).', $row !== null ? 'text' : null,
                    $group['label'] ?? __('Contenu'), $row);
            }
            $this->validation->check(! $complete || ! $group['required'] || count($blocks) === 1,
                'Renseignez le contenu de ce groupe.', label: $group['label'] ?? __('Contenu'));
            foreach ($blocks as $block) {
                $this->ensure(($block['type'] ?? '') === $group['allowed_blocks'][0], __('Format de bloc non autorisé.'));
                $data = $block['data'] ?? [];
                $id = $this->identity($data, new DocumentRevision, $seen);
                $blockStatus = $optional ? $this->deletion($id, $deleted, $old, $user, $parentDeleted) : [];
                $blockDeleted = $parentDeleted || ($blockStatus['deleted_at'] ?? null) !== null;
                $validateBlock = $complete && ! $blockDeleted;
                $required = $group['required'] || $optional;
                if ($paragraph) {
                    $values = ['text' => $this->text($data['text'] ?? null, $group['max_text_length'], $validateBlock && $required, 'text', __('Texte'), $id)];
                } elseif ($group['item_format'] === 'alarms') {
                    $unit = $this->text($data['unit'] ?? null, 30, $validateBlock && ($required || ListGroupContent::hasContent([$block], $deleted)), 'unit', __('Unité'), $id);
                    $alarms = [];
                    $codes = [];
                    foreach ($data['alarms'] ?? [] as $alarm) {
                        $alarmId = $this->identity($alarm, new DocumentRevision, $seen);
                        $status = $this->deletion($alarmId, $deleted, $old, $user, $optional && $blockDeleted);
                        $active = ! $blockDeleted && ! $status['deleted_at'];
                        $code = $alarm['code'] ?? null;
                        $value = $alarm['value'] ?? null;
                        $validCode = in_array($code, ['AH', 'AL', 'WH', 'WL'], true);
                        $this->validation->check(! $active || ($code === null ? ! $validateBlock : $validCode), 'Choisissez un type d’alarme valide.', 'code', __('Type'), $alarmId);
                        if ($active && $validCode) {
                            $this->validation->check(! isset($codes[$code]), 'Code d’alarme dupliqué.', 'code', __('Type'), $alarmId);
                            $codes[$code] = true;
                        }
                        $this->validation->check(! $active || (blank($value) ? ! $validateBlock : is_numeric($value)),
                            'La valeur d’alarme doit être numérique.', 'value', __('Valeur'), $alarmId);
                        $alarms[] = ['id' => $alarmId, 'code' => $code, 'value' => is_numeric($value) ? $value + 0 : null,
                            ...$this->timing($alarm, $alarmId, $active), ...$status];
                    }
                    $this->validation->check(! $validateBlock || ! $required || $codes !== [],
                        'Ajoutez au moins une alarme active à la liste obligatoire.', label: $group['label'] ?? __('Alarmes'));
                    $values = ['unit' => $unit, 'alarms' => $alarms];
                } else {
                    $values = ['items' => $this->items($data['items'] ?? [], [...$group, 'required' => $required], $deleted, $old, $user, $seen, $validateBlock, $blockDeleted)];
                }
                $result[$group['key']][] = ['type' => $block['type'], 'data' => ['id' => $id, ...$values, ...$blockStatus]];
            }
        }

        return $result;
    }

    private function items(array $items, array $group, array $deleted, array $old, User $user, array &$seen, bool $complete, bool $parent, int $level = 1): array
    {
        $nested = $group['allowed_blocks'][0] === 'nested_list';
        $this->ensure($level <= ($nested ? min(6, $group['max_depth']) : 1), __('Profondeur de liste dépassée.'));
        $result = [];
        $position = 0;
        foreach ($items as $item) {
            $id = $this->identity($item, new DocumentRevision, $seen);
            $status = $this->deletion($id, $deleted, $old, $user, $parent && ($group['optional'] ?? false));
            $active = ! $parent && ! $status['deleted_at'];
            if ($active) {
                $position++;
            }
            $required = $complete && $active;
            if (in_array($group['item_format'], ['parameters', 'timers'], true)) {
                $value = ['code' => ! $active && isset($old[$id]['code']) ? $old[$id]['code'] : ($group['item_format'] === 'parameters' ? 'P' : 'T').str_pad((string) $position, 2, '0', STR_PAD_LEFT),
                    'value' => $this->text($item['value'] ?? null, $group['max_text_length'], $required, 'value', __('Valeur'), $id),
                    'description' => $this->text($item['description'] ?? null, $group['max_text_length'], $required, 'description', __('Description'), $id)];
                if ($group['item_format'] === 'timers') {
                    $value += array_filter($this->timing($item, $id, $active), fn (mixed $value): bool => $value !== null);
                }
            } else {
                $value = ['text' => $this->text($item['text'] ?? null, $group['max_text_length'], $required, 'text', __('Texte'), $id)];
                if ($nested) {
                    $value['show_bullet'] = (bool) ($item['show_bullet'] ?? true);
                }
            }
            $children = $item['children'] ?? [];
            if ($children !== []) {
                $value['children'] = $this->items($children, $group, $deleted, $old, $user, $seen, $complete, ! $active, $level + 1);
            }
            $result[] = ['id' => $id, ...$value, ...$status];
        }
        if ($complete && $group['required'] && ! $parent && $level === 1) {
            $this->validation->check($position >= 1, 'Ajoutez au moins un élément actif à la liste.', label: $group['label'] ?? __('Éléments'));
        }

        return $result;
    }

    private function timing(array $row, string $id, bool $active): array
    {
        $delay = ($row['delay_enabled'] ?? true) ? ($row['delay'] ?? null) : null;
        $condition = ($row['condition_enabled'] ?? true) ? ($row['condition'] ?? null) : null;
        $this->validation->check(! $active || blank($delay) || (is_numeric($delay) && $delay >= 1),
            'Le retard doit être supérieur ou égal à 1 s.', 'delay', __('Durée du retard'), $id);
        $condition = $this->text($condition, 255, $active && ($row['condition_enabled'] ?? false), 'condition', __('Condition'), $id);

        return ['delay' => is_numeric($delay) ? $delay + 0 : null, ...(filled($condition) ? ['condition' => trim($condition)] : [])];
    }

    private function text(mixed $value, int $limit, bool $required, string $field, string $label, string $row): ?string
    {
        $this->validation->check($value === null || is_string($value), 'Valeur textuelle attendue.', $field, $label, $row);
        $text = is_string($value) ? $value : null;
        if ($value === $text) {
            $this->validation->check(mb_strlen($text ?? '') <= $limit && (! $required || filled($text)),
                'Texte manquant ou trop long.', $field, $label, $row);
        }

        return $text;
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            $this->validation->check(false, $message);
            throw ValidationException::withMessages(['document' => __($message)]);
        }
    }

    /** Index sémantique commun au journal et au futur export. */
    public function index(array $tree): array
    {
        $nodes = [];
        if (isset($tree['id']) && is_string($tree['id']) && Str::isUuid($tree['id'])) {
            $nodes[$tree['id']] = $tree;
        }
        foreach ($tree as $child) {
            if (is_array($child)) {
                $nodes += $this->index($child);
            }
        }

        return $nodes;
    }

    /** Adaptation d'interface uniquement : les UUID de tableaux ne sont jamais stockés. */
    public function formState(array $tree, ?array $rubricPositions = null): array
    {
        $sections = [];
        foreach ($tree['sections'] ?? [] as $section) {
            $equipments = [];
            foreach ($section['equipments'] as $equipment) {
                $rubrics = [];
                $rows = $rubricPositions === null ? $equipment['rubrics'] : $this->orderRubrics($equipment['rubrics'], $rubricPositions);
                foreach ($rows as $rubric) {
                    $rubrics[$rubric['id']] = ['type' => 'rubric_'.$rubric['source_key'], 'data' => [
                        '_tracking_id' => $rubric['id'], 'rubric_id' => $rubric['source_key'], 'content' => $this->interfaceValues($rubric['content']),
                        ...(! isset($rubric['display_name']) ? [] : ['display_name' => $rubric['display_name']]),
                    ]];
                }
                $equipments[$equipment['id']] = ['_tracking_id' => $equipment['id'], 'equipment_type_id' => $equipment['source_key'], 'tag' => $equipment['tag'], 'description' => $equipment['description'], 'rubrics' => $rubrics];
            }
            $sections[$section['id']] = ['type' => $section['family'], 'data' => ['_tracking_id' => $section['id'], 'equipments' => $equipments]];
        }

        return ['sections' => $sections];
    }

    private function orderRubrics(array $rubrics, array $positions): array
    {
        // Les rubriques absentes du catalogue restent à la fin, dans leur ordre d'origine.
        usort($rubrics, fn (array $left, array $right): int => ($positions[$left['source_key']] ?? PHP_INT_MAX) <=> ($positions[$right['source_key']] ?? PHP_INT_MAX));

        return $rubrics;
    }

    private function interfaceValues(array $tree): array
    {
        $result = [];
        foreach ($tree as $key => $value) {
            if (in_array($key, ['deleted_at', 'deleted_by', 'deleted_individually'], true)) {
                continue;
            }
            $result[$key === 'id' ? '_tracking_id' : $key] = is_array($value) ? $this->interfaceValues($value) : $value;
        }

        return $result;
    }
}
