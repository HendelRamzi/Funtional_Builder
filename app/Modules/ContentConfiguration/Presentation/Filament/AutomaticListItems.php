<?php

namespace App\Modules\ContentConfiguration\Presentation\Filament;

use App\Modules\ContentConfiguration\Application\NormalizeListInput;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** Propositions de saisie propres à chaque liste, sans modifier son format métier. */
final class AutomaticListItems
{
    public static function configure(Repeater $list): Repeater
    {
        return $list->meta('automatic_text_items', true)->defaultItems(0)
            ->addAction(fn (Action $action): Action => $action->hidden())
            ->addBetweenAction(fn (Action $action): Action => $action->hidden())
            ->aboveContent(fn (): HtmlString => new HtmlString(view('filament.pages.partials.nested-list-styles')->render()))
            ->afterStateHydrated(function (Repeater $component): void {
                // Conserver l'hydratation native des clés de Repeater.
                $component->hydrateItems();
                self::ensureProposal($component);
            })
            ->afterStateUpdated(fn (Repeater $component) => self::ensureProposal($component))
            ->mutateDehydratedStateUsing(fn (?array $state): array => array_values(NormalizeListInput::clean(['items' => $state ?? []])['items']));
    }

    public static function text(TextInput $field): TextInput
    {
        return $field->live(debounce: 400)
            ->required(fn (TextInput $component): bool => ! NormalizeListInput::isPlaceholder(self::row($component)))
            ->rule('exclude', fn (TextInput $component): bool => NormalizeListInput::isPlaceholder(self::row($component)))
            ->extraFieldWrapperAttributes(fn (TextInput $component): array => [
                'class' => 'document-list-input',
                'data-list-placeholder' => NormalizeListInput::isPlaceholder(self::row($component)) ? 'true' : 'false',
                'x-data' => '{}',
                'x-on:input' => "if (\$event.target.value?.trim()) \$el.dataset.listPlaceholder = 'false'",
            ])
            ->afterStateUpdated(function (TextInput $component, ?string $state): void {
                if (blank($state) || $component->isDisabled() || $component->isReadOnly()) {
                    return;
                }
                $list = $component->getContainer()->getParentComponent();
                $key = (string) str($component->getContainer()->getStatePath())->afterLast('.');
                $items = $list->getRawState() ?? [];
                if (! isset($items[$key])) {
                    return;
                }
                $items[$key]['_placeholder'] = false;
                $keys = array_keys($items);
                $position = array_search($key, $keys, true) + 1;
                $next = $keys[$position] ?? null;
                if ($next !== null && NormalizeListInput::isPlaceholder($items[$next])) {
                    $list->rawState($items);

                    return;
                }
                $list->rawState(array_slice($items, 0, $position, true)
                    + [(string) Str::uuid() => self::proposal()]
                    + array_slice($items, $position, null, true));
            });
    }

    public static function marker(): Hidden
    {
        return Hidden::make('_placeholder')->default(false);
    }

    public static function proposal(): array
    {
        return ['_tracking_id' => (string) Str::uuid(), '_placeholder' => true, 'text' => '', 'show_bullet' => true, 'children' => []];
    }

    private static function row(TextInput $field): array
    {
        return data_get($field->getLivewire(), $field->getContainer()->getStatePath(), []) ?? [];
    }

    private static function ensureProposal(Repeater $list): void
    {
        if ($list->isDisabled() || ! $list->isAddable()) {
            return;
        }
        $items = $list->getRawState() ?? [];
        if (($list->getName() === 'children' && $items === []) || ($items !== [] && NormalizeListInput::isPlaceholder(end($items)))) {
            return;
        }
        $items[(string) Str::uuid()] = self::proposal();
        $list->rawState($items);
    }
}
