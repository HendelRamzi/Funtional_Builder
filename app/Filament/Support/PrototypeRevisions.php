<?php

namespace App\Filament\Support;

use App\Modules\ContentConfiguration\Application\AlarmDelayText;
use App\Modules\ContentConfiguration\Application\NormalizeListInput;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** Suivi du seul compositeur d'essai, sans révision persistante. */
final class PrototypeRevisions
{
    /** Les identifiants suivent les lignes malgré la réhydratation des modales. */
    public static function identify(array $state, bool $node = false): array
    {
        if ($node) {
            $state['_tracking_id'] ??= (string) Str::uuid();
        }
        foreach ($state as $key => $value) {
            if (! is_array($value)) {
                continue;
            }
            if (in_array($key, ['sections', 'equipments', 'rubrics', 'items', 'children', 'alarms'], true)) {
                foreach ($value as $index => $item) {
                    $value[$index] = self::identify($item, ! isset($item['type']));
                }
                $state[$key] = $value;
            } else {
                $state[$key] = self::identify($value, $key === 'data' && isset($state['type']));
            }
        }

        return $state;
    }

    /** La comparaison a besoin des valeurs des lignes et de l’ordre historique des listes. */
    public static function reference(array $state, bool $comparisonOnly = false): array
    {
        if (NormalizeListInput::isPlaceholder($state)) {
            return [];
        }
        $reference = [];
        if (isset($state['_tracking_id'])) {
            $row = $state;
            if ($comparisonOnly) {
                $row = array_filter($state, fn (mixed $value): bool => ! is_array($value));
                if (isset($state['items'])) {
                    $row['items'] = array_map(fn (string $id): array => ['_tracking_id' => $id], array_column($state['items'], '_tracking_id'));
                }
            }
            $reference[$state['_tracking_id']] = $row;
        }
        foreach ($state as $value) {
            if (is_array($value)) {
                $reference += self::reference($value, $comparisonOnly);
            }
        }

        return $reference;
    }

    public static function identity(): Hidden
    {
        return Hidden::make('_tracking_id')->default(fn (): string => (string) Str::uuid())
            ->afterStateHydrated(function (Hidden $component, ?string $state): void {
                if (blank($state)) {
                    $component->state((string) Str::uuid());
                }
            });
    }

    /** Extension facultative du générateur partagé ; seules ses listes restent répétables. */
    public static function decorate(Component $component): Component
    {
        $children = $component->getDefaultChildComponents();
        if (is_array($children) && $children !== []) {
            foreach ($children as $child) {
                if ($child instanceof Component) {
                    self::decorate($child);
                }
            }
            if ($component instanceof Block || $component instanceof Repeater) {
                $children[] = self::identity();
            }
            $component->schema($children);
        }
        if ($component instanceof Builder && $component->getMeta('optional_group')) {
            self::collection($component, customAddAction: true)
                ->addable(fn (Builder $builder): bool => ! self::deleted($builder) && empty($builder->getRawState()))
                ->maxItems(1);
            foreach ($children as $block) {
                if ($block instanceof Block) {
                    $label = $block->getLabel();
                    $block->label(fn (?array $state, object $livewire): HtmlString => $state === null
                        ? new HtmlString(e($label))
                        : self::line($livewire, $state, (string) $label));
                }
            }
        }
        if ($component instanceof Repeater) {
            self::collection($component, reorderable: true);
            if ($prefix = $component->getMeta('code_prefix')) {
                $component->mutateDehydratedStateUsing(function (array $state, Repeater $component) use ($prefix): array {
                    $position = 0;
                    foreach ($state as &$item) {
                        if (! isset($component->getLivewire()->revisionDeleted[$item['_tracking_id'] ?? ''])) {
                            $item['code'] = $prefix.str_pad((string) ++$position, 2, '0', STR_PAD_LEFT);
                        }
                    }
                    unset($item);

                    return array_values($state);
                });
            }
            $names = array_map(fn (Component $child): ?string => $child instanceof Field ? $child->getName() : null, $children);
            if (in_array('text', $names, true)) {
                $component->itemLabel(function (array $state, Repeater $component): HtmlString {
                    $page = $component->getLivewire();
                    $id = $state['_tracking_id'] ?? '';
                    $original = $page->revisionReference[$id]['text'] ?? null;
                    $label = self::line($page, $state, $state['text'] ?? 'Nouvel élément', $original, self::deleted($component));

                    if ($component->getMeta('automatic_text_items') && isset($page->revisionDeleted[$id])) {
                        return new HtmlString('<span class="document-list-deleted">'.$label.' <small>Supprimé</small></span>');
                    }

                    return $label;
                });
            }
        }
        if ($component instanceof Field && ! $component instanceof Hidden && ! $component instanceof Builder && ! $component instanceof Repeater) {
            self::field($component);
        }

        return $component;
    }

    public static function deleted(Component $component): bool
    {
        $path = $component->getStatePath();
        do {
            $id = data_get($component->getLivewire(), $path.'._tracking_id');
            if ($id && isset($component->getLivewire()->revisionDeleted[$id])) {
                return true;
            }
            $parent = (string) str($path)->beforeLast('.');
            if ($parent === $path) {
                break;
            }
            $path = $parent;
        } while ($path !== '');

        return false;
    }

    /** Ignore les règles des contenus supprimés et bloque leur saisie. */
    public static function field(Field $field, bool $neutralText = false, bool $liveComparison = false): Field
    {
        $field->rule('exclude', fn (Field $component): bool => self::deleted($component));
        $field->extraAttributes(function (Field $component): array {
            $rowPath = (string) str($component->getStatePath())->beforeLast('.');
            $id = data_get($component->getLivewire(), $rowPath.'._tracking_id');

            return $id ? ['data-document-validation-field' => $id.':'.$component->getName()] : [];
        }, merge: true);
        if ($field instanceof Textarea || $field instanceof TextInput) {
            $field->readOnly(fn (Field $component): bool => self::deleted($component))
                ->extraInputAttributes(function (Field $component) use ($neutralText): array {
                    if (! $component->getLivewire()->showRevisionChanges) {
                        return [];
                    }

                    if ($neutralText) {
                        return self::deleted($component) ? ['style' => 'text-decoration: line-through;'] : [];
                    }

                    $row = data_get($component->getLivewire(), (string) str($component->getStatePath())->beforeLast('.'), []);
                    $old = $component->getLivewire()->revisionReference[$row['_tracking_id'] ?? ''] ?? null;
                    $changed = $old !== null && (string) ($old[$component->getName()] ?? '') !== (string) $component->getRawState();

                    return ['style' => self::style(self::deleted($component) ? 'deleted' : ($old === null || $changed ? 'added' : 'unchanged'))];
                })
                ->helperText(function (Field $component) use ($neutralText, $liveComparison): ?HtmlString {
                    if (! $component->getLivewire()->showRevisionChanges) {
                        return null;
                    }

                    $row = data_get($component->getLivewire(), (string) str($component->getStatePath())->beforeLast('.'), []);
                    $original = $component->getLivewire()->revisionReference[$row['_tracking_id'] ?? ''][$component->getName()] ?? null;
                    $current = (string) $component->getRawState();
                    $livePath = $liveComparison && ! $component->isDisabled() ? $component->getStatePath() : null;
                    if ($original === null || self::deleted($component) || ($livePath === null && (string) $original === $current)) {
                        return null;
                    }

                    return $neutralText
                        ? self::rubricLine($component->getLivewire(), $row, $current, (string) $original, badgeField: $component->getName(), livePath: $livePath)
                        : self::line($component->getLivewire(), $row, $current, (string) $original);
                });
        } else {
            $field->disabled(fn (Field $component): bool => self::deleted($component))->dehydrated();
        }
        if ($field instanceof Select && $field->getName() === 'code') {
            $field->disableOptionWhen(function (Select $component, string $value, mixed $state): bool {
                foreach ($component->getParentRepeater()->getRawState() ?? [] as $row) {
                    if (! isset($component->getLivewire()->revisionDeleted[$row['_tracking_id'] ?? '']) && ($row['code'] ?? null) === $value && $value !== $state) {
                        return true;
                    }
                }

                return false;
            });
        }
        if (in_array($field->getName(), ['tag', 'code'], true)) {
            $field->rule(fn (Field $component): Closure => function (string $attribute, mixed $value, Closure $fail) use ($component): void {
                $rows = $component->getParentRepeater()?->getRawState() ?? [];
                $count = 0;
                foreach ($rows as $row) {
                    if (! isset($component->getLivewire()->revisionDeleted[$row['_tracking_id'] ?? '']) && ($row[$component->getName()] ?? null) === $value) {
                        $count++;
                    }
                }
                if ($count > 1) {
                    $fail('Cette valeur est déjà utilisée par un élément actif.');
                }
            });
        }

        return $field;
    }

    /** La suppression ne retire que les ajouts ; les éléments initiaux sont conservés. */
    public static function collection(Builder|Repeater $component, bool $reorderable = false, bool $customAddAction = false): Builder|Repeater
    {
        $minimum = $component->getMinItems();
        $maximum = $component->getMaxItems();
        $component->addable(fn (Builder|Repeater $component): bool => ! self::deleted($component))
            ->partiallyRenderAfterActionsCalled(fn (Builder|Repeater $component): bool => method_exists($component->getLivewire(), 'saveDocument'))
            ->reorderable(fn (Builder|Repeater $component): bool => $reorderable && ! self::deleted($component));
        if (! $customAddAction) {
            $component->addAction(fn (Action $action): Action => $action
                ->visible(fn (Builder|Repeater $component): bool => ! $component->getMeta('automatic_text_items'))
                ->authorize(fn (Builder|Repeater $component): bool => ! $component->isDisabled() && ! self::deleted($component)));
        }
        $component->minItems(fn (Builder|Repeater $component): ?int => self::deleted($component) ? null : ($minimum === null ? null : $minimum + self::deletedCount($component)))
            ->maxItems(fn (Builder|Repeater $component): ?int => self::deleted($component) ? null : ($maximum === null ? null : $maximum + self::deletedCount($component)))
            ->rule('exclude', fn (Builder|Repeater $component): bool => self::deleted($component));
        $component->deleteAction(fn (Action $action): Action => $action
            ->visible(fn (array $arguments, Builder|Repeater $component): bool => self::canChange($component, $arguments))
            ->authorize(fn (array $arguments, Builder|Repeater $component): bool => self::canChange($component, $arguments))
            ->action(function (array $arguments, Builder|Repeater $component): void {
                $state = $component->getRawState() ?? [];
                $key = $arguments['item'];
                $row = self::row($component, $state[$key]);
                $id = $row['_tracking_id'];
                if (isset($component->getLivewire()->revisionReference[$id])) {
                    $component->getLivewire()->revisionDeleted[$id] = $row;
                    $component->getLivewire()->revisionDeletedLocations[$id][] = $component->getStatePath().'.'.$key.($component instanceof Builder ? '.data' : '');
                } else {
                    unset($state[$key]);
                    $component->rawState($state);
                }
                $component->callAfterStateUpdated();
                if ($component->shouldPartiallyRenderAfterActionsCalled()) {
                    $component->partiallyRender();
                }
            }))
            ->extraItemActions([fn (): Action => Action::make('restoreContent')->label(__('Restaurer'))->icon(Heroicon::ArrowUturnLeft)
                ->visible(fn (array $arguments, Builder|Repeater $component): bool => self::canRestore($component, $arguments))
                ->authorize(fn (array $arguments, Builder|Repeater $component): bool => self::canRestore($component, $arguments))
                ->action(function (array $arguments, Builder|Repeater $component): void {
                    $row = self::row($component, $component->getRawState()[$arguments['item']]);
                    unset($component->getLivewire()->revisionDeleted[$row['_tracking_id']]);
                    if ($component->shouldPartiallyRenderAfterActionsCalled()) {
                        $component->partiallyRender();
                    }
                }),
                ...($component->getName() === 'sections' ? [] : [fn (): Action => self::purgeAction()]),
            ]);
        if ($component instanceof Builder) {
            $component->rule(fn (Builder $component): Closure => function (string $attribute, mixed $value, Closure $fail) use ($component): void {
                $types = [];
                foreach ($component->getRawState() ?? [] as $item) {
                    if (! isset($component->getLivewire()->revisionDeleted[$item['data']['_tracking_id'] ?? ''])) {
                        $types[] = $item['type'];
                    }
                }
                if (count($types) !== count(array_unique($types))) {
                    $fail('Un seul élément actif de chaque type est autorisé.');
                }
            });
            $component->editAction(fn (Action $action): Action => $action
                ->visible(fn (array $arguments, Builder $component): bool => $component->hasBlockPreviews() && self::canChange($component, $arguments))
                ->authorize(fn (array $arguments, Builder $component): bool => self::canChange($component, $arguments))
                ->beforeFormFilled(function (Builder $component): void {
                    $page = $component->getLivewire();
                    $page->revisionModalSnapshots[count($page->mountedActions) - 1] = $page->revisionDeleted;
                })
                ->beforeFormValidated(fn (Builder $component) => $component->getLivewire()->protectRevisionDeletions(includeDocument: false))
                ->after(function (Builder $component): void {
                    $page = $component->getLivewire();
                    // La sauvegarde native réattribue les clés de listes : retrouver les identifiants stables.
                    $page->revisionDeletedLocations = self::locations($page->data, 'data', $page->revisionDeleted);
                    $page->protectRevisionDeletions();
                    unset($page->revisionModalSnapshots[count($page->mountedActions) - 1]);
                }));
        }

        return $component;
    }

    private static function deletedCount(Builder|Repeater $component): int
    {
        return count(array_filter($component->getRawState() ?? [], fn (array $item): bool => isset($component->getLivewire()->revisionDeleted[self::row($component, $item)['_tracking_id'] ?? ''])));
    }

    /** Les éléments barrés ne consomment pas l'unique occurrence d'un type de bloc. */
    public static function blockLimit(Block $component): int
    {
        $builder = $component->getContainer()->getParentComponent();
        $count = 0;
        foreach ($builder->getRawState() ?? [] as $item) {
            if (($item['type'] ?? '') === $component->getName() && isset($component->getLivewire()->revisionDeleted[$item['data']['_tracking_id'] ?? ''])) {
                $count++;
            }
        }

        return 1 + $count;
    }

    public static function row(Builder|Repeater $component, array $item): array
    {
        return $component instanceof Builder ? $item['data'] : $item;
    }

    private static function canChange(Builder|Repeater $component, array $arguments): bool
    {
        $item = ($component->getRawState() ?? [])[$arguments['item'] ?? ''] ?? null;
        if ($item === null || $component->isDisabled() || self::deleted($component)) {
            return false;
        }

        return ! isset($component->getLivewire()->revisionDeleted[self::row($component, $item)['_tracking_id'] ?? '']);
    }

    private static function canRestore(Builder|Repeater $component, array $arguments): bool
    {
        $item = ($component->getRawState() ?? [])[$arguments['item'] ?? ''] ?? null;

        if ($item === null || $component->isDisabled() || self::deleted($component)) {
            return false;
        }

        $deleted = $component->getLivewire()->revisionDeleted[self::row($component, $item)['_tracking_id'] ?? ''] ?? null;

        return $deleted !== null && ! ($deleted['_permanent_deletion'] ?? false);
    }

    private static function purgeAction(): Action
    {
        $allowed = fn (array $arguments, Builder|Repeater $component): bool => ($component->getLivewire()->canEdit ?? false)
            && (auth()->user()?->isSuperAdmin() ?? false) && self::canRestore($component, $arguments);

        return Action::make('purgeDeletedContent')->label(__('Supprimer définitivement'))->icon(Heroicon::OutlinedTrash)
            ->color('danger')->iconButton()->requiresConfirmation()
            ->modalDescription(__('Enregistrez le brouillon pour appliquer ce retrait définitif.'))
            ->visible($allowed)->authorize($allowed)
            ->action(function (array $arguments, Builder|Repeater $component): void {
                $state = $component->getRawState();
                $key = $arguments['item'];
                $id = self::row($component, $state[$key])['_tracking_id'];
                $page = $component->getLivewire();
                $page->revisionDeleted[$id]['_permanent_deletion'] = true;
                unset($page->revisionDeletedLocations[$id], $state[$key]);
                $component->rawState($state);
                $component->callAfterStateUpdated();
                if ($component->shouldPartiallyRenderAfterActionsCalled()) {
                    $component->partiallyRender();
                }
            });
    }

    /** Les valeurs supprimées sont rétablies même après une mise à jour directe de l'état. */
    public static function protect(array $state, array $deleted): array
    {
        if (isset($deleted[$state['_tracking_id'] ?? '']) && ! ($deleted[$state['_tracking_id']]['_permanent_deletion'] ?? false)) {
            return $deleted[$state['_tracking_id']];
        }
        foreach ($state as $key => $value) {
            if (is_array($value)) {
                $state[$key] = self::protect($value, $deleted);
            }
        }

        return $state;
    }

    /** Les chemins verrouillés protègent aussi un identifiant masqué ou une ligne retirée du payload. */
    public static function locations(array $state, string $path, array $deleted): array
    {
        $locations = [];
        if (isset($deleted[$state['_tracking_id'] ?? ''])) {
            $locations[$state['_tracking_id']] = [$path];
        }
        foreach ($state as $key => $value) {
            if (is_array($value)) {
                $locations += self::locations($value, $path.'.'.$key, $deleted);
            }
        }

        return $locations;
    }

    public static function style(string $status): string
    {
        return match ($status) {
            'deleted' => 'color: #dc2626; text-decoration: line-through;',
            'added' => 'color: #dc2626;',
            default => '',
        };
    }

    public static function alarmText(array $alarm, string $unit): string
    {
        return ($alarm['code'] ?? '').' – '.($alarm['value'] ?? '').' '.$unit
            .app(AlarmDelayText::class)->suffix($alarm['delay'] ?? null, $alarm['condition'] ?? null);
    }

    public static function structuredText(array $item, string $prefix, int $position): string
    {
        return $prefix.str_pad((string) $position, 2, '0', STR_PAD_LEFT).' - '.($item['value'] ?? '').' - '.($item['description'] ?? '')
            .($prefix === 'T' ? app(AlarmDelayText::class)->suffix($item['delay'] ?? null, $item['condition'] ?? null) : '');
    }

    /** Retrouve aussi la suppression d'un parent hors de la modale courante. */
    public static function deletedId(object $page, string $id): bool
    {
        return self::findDeleted($page->data, $id, $page->revisionDeleted) ?? false;
    }

    private static function findDeleted(array $state, string $id, array $deleted, bool $ancestor = false): ?bool
    {
        $ancestor = $ancestor || isset($deleted[$state['_tracking_id'] ?? '']);
        if (($state['_tracking_id'] ?? null) === $id) {
            return $ancestor;
        }
        foreach ($state as $value) {
            if (is_array($value)) {
                $found = self::findDeleted($value, $id, $deleted, $ancestor);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    public static function lineStatus(object $page, array $row, string $text, ?string $original = null, bool $deleted = false): ?string
    {
        if (! $page->showRevisionChanges) {
            return null;
        }

        $id = $row['_tracking_id'] ?? '';
        if ($deleted || isset($page->revisionDeleted[$id])) {
            return 'deleted';
        }

        $old = $page->revisionReference[$id] ?? null;
        if ($old === null) {
            return 'added';
        }

        $formatChanged = (bool) ($old['show_bullet'] ?? true) !== (bool) ($row['show_bullet'] ?? true);

        return $original !== null && ($original !== $text || $formatChanged) ? 'modified' : null;
    }

    /** Compare une ligne entière et échappe son texte avant de produire le HTML. */
    public static function line(object $page, array $row, string $text, ?string $original = null, bool $deleted = false): HtmlString
    {
        return new HtmlString(match (self::lineStatus($page, $row, $text, $original, $deleted)) {
            'deleted' => '<span data-revision="deleted" style="'.self::style('deleted').'">'.e($original ?? $text).'</span>',
            'added' => '<span data-revision="added" style="'.self::style('added').'">'.e($text).'</span>',
            'modified' => '<span data-revision="modified"><span style="display: block; '.self::style('deleted').'">'.e($original).'</span><span style="display: block; '.self::style('added').'">'.e($text).'</span></span>',
            default => e($text),
        });
    }

    public static function badgeTooltip(object $page, array $row, string $status, ?string $field = null): ?string
    {
        return method_exists($page, 'revisionBadgeTooltip') ? $page->revisionBadgeTooltip($row, $status, $field) : null;
    }

    /** L'aperçu de rubrique affiche la valeur historique sans modifier le contenu de la révision. */
    public static function rubricLine(object $page, array $row, string $text, ?string $original = null, bool $parentDeleted = false, bool $rubricAdded = false, ?string $badgeField = null, ?string $livePath = null): HtmlString
    {
        $status = $livePath === null ? self::lineStatus($page, $row, $text, $original, $parentDeleted) : 'modified';
        if ($status === null || ($status === 'added' && $rubricAdded)) {
            return new HtmlString(e($text));
        }

        return new HtmlString(view('filament.pages.partials.rubric-revision-line', [
            'status' => $status,
            'text' => $text,
            'original' => $original,
            'parentDeleted' => $parentDeleted,
            'tooltip' => ($status === 'deleted' && $parentDeleted) || ($livePath !== null && $text === $original)
                ? null
                : self::badgeTooltip($page, $row, $status, $badgeField),
            'livePath' => $livePath,
        ])->render());
    }
}
