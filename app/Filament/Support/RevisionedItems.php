<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;

/** Suivi visuel temporaire partagé par les blocs et les lignes du prototype. */
class RevisionedItems
{
    /** @return array<Hidden> */
    public static function fields(): array
    {
        return [
            Hidden::make('_revision')->default('added')->in(['unchanged', 'added', 'deleted']),
            Hidden::make('_restore_revision'),
            Hidden::make('_insertion_anchor')->default(false),
        ];
    }

    /** Une suppression d’ancêtre prend priorité sur le statut local. */
    public static function status(Component $component): string
    {
        $path = $component->getStatePath();
        $status = 'unchanged';
        do {
            $revision = data_get($component->getLivewire(), $path.'._revision');
            if ($revision === 'deleted') {
                return 'deleted';
            }
            if ($revision === 'added') {
                $status = 'added';
            }
            $parent = (string) str($path)->beforeLast('.');
            if ($parent === $path) {
                break;
            }
            $path = $parent;
        } while ($path !== '');

        return $status;
    }

    /** Conserve l’action d’ajout native et replace son résultat après le curseur. */
    public static function configure(Builder|Repeater $component): Builder|Repeater
    {
        $component
            ->addable(fn (Builder|Repeater $component): bool => self::status($component) !== 'deleted')
            ->reorderable(fn (Builder|Repeater $component): bool => self::status($component) !== 'deleted')
            ->addAction(function (Action $action): Action {
                $nativeAdd = $action->getActionFunction();

                return $action->action(function (array $arguments, Builder|Repeater $component, array $data = []) use ($nativeAdd): void {
                    $before = $component->getRawState() ?? [];
                    $component->evaluate($nativeAdd, ['arguments' => $arguments, 'component' => $component, 'data' => $data]);
                    $items = $component->getRawState();
                    $newKey = array_key_last($items);
                    $anchor = null;
                    foreach ($before as $key => $item) {
                        if (self::itemData($component, $item)['_insertion_anchor'] ?? false) {
                            $anchor = $key;
                        }
                    }
                    $newItem = $items[$newKey];
                    unset($items[$newKey]);
                    $ordered = [];
                    foreach ($items as $key => $item) {
                        self::setMetadata($component, $item, '_insertion_anchor', false);
                        $ordered[$key] = $item;
                        if ($key === $anchor) {
                            $ordered[$newKey] = $newItem;
                        }
                    }
                    if ($anchor === null) {
                        $ordered[$newKey] = $newItem;
                    }
                    self::setMetadata($component, $ordered[$newKey], '_insertion_anchor', true);
                    $component->rawState($ordered);
                });
            })
            ->deleteAction(fn (Action $action): Action => $action
                ->visible(fn (array $arguments, Builder|Repeater $component): bool => self::status($component) !== 'deleted'
                    && (self::itemData($component, $component->getRawState()[$arguments['item']])['_revision'] ?? null) !== 'deleted')
                ->action(function (array $arguments, Builder|Repeater $component): void {
                    $items = $component->getRawState();
                    $key = $arguments['item'];
                    if (! isset($items[$key])) {
                        return;
                    }
                    $keys = array_keys($items);
                    $index = array_search($key, $keys, true);
                    $anchor = $key;
                    foreach ($items as &$item) {
                        self::setMetadata($component, $item, '_insertion_anchor', false);
                    }
                    unset($item);
                    $revision = self::itemData($component, $items[$key])['_revision'] ?? 'added';
                    if ($revision === 'added') {
                        unset($items[$key]);
                        $anchor = $index > 0 ? $keys[$index - 1] : null;
                    } else {
                        self::setMetadata($component, $items[$key], '_restore_revision', $revision);
                        self::setMetadata($component, $items[$key], '_revision', 'deleted');
                    }
                    if ($anchor !== null) {
                        self::setMetadata($component, $items[$anchor], '_insertion_anchor', true);
                    }
                    $component->rawState($items);
                    $component->callAfterStateUpdated();
                }))
            ->extraItemActions([
                // Les actions doivent être instanciées séparément pour chaque clone.
                fn (): Action => Action::make('restoreContent')->label(__('Restaurer'))->icon(Heroicon::ArrowUturnLeft)
                    ->visible(fn (array $arguments, Builder|Repeater $component): bool => self::status($component) !== 'deleted'
                        && (self::itemData($component, $component->getRawState()[$arguments['item']])['_revision'] ?? null) === 'deleted')
                    ->action(function (array $arguments, Builder|Repeater $component): void {
                        $items = $component->getRawState();
                        $key = $arguments['item'];
                        $revision = self::itemData($component, $items[$key])['_restore_revision'] ?? 'unchanged';
                        self::setMetadata($component, $items[$key], '_revision', $revision);
                        self::setMetadata($component, $items[$key], '_insertion_anchor', false);
                        $component->rawState($items);
                    }),
            ]);

        if ($component instanceof Builder) {
            $component->addBetweenAction(fn (Action $action): Action => $action->hidden());
        }

        return $component;
    }

    /** @return array<string, mixed> */
    private static function itemData(Builder|Repeater $component, array $item): array
    {
        return $component instanceof Builder ? ($item['data'] ?? []) : $item;
    }

    /** Écrit les mêmes marqueurs malgré les enveloppes différentes des deux champs. */
    private static function setMetadata(Builder|Repeater $component, array &$item, string $key, mixed $value): void
    {
        if ($component instanceof Builder) {
            $item['data'][$key] = $value;
        } else {
            $item[$key] = $value;
        }
    }
}
