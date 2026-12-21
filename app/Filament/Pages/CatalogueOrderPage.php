<?php

namespace App\Filament\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Throwable;

abstract class CatalogueOrderPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.catalogue-order';

    /** @var list<string> */
    #[Locked]
    public array $catalogueIds = [];

    public static function canAccess(): bool
    {
        return Settings::canManageCatalogue();
    }

    public function mount(): void
    {
        $this->isTableReordering = true;
        $this->reloadCatalogue();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->catalogueQuery())
            ->columns([TextColumn::make('label')->label($this->columnLabel())])
            ->recordTitleAttribute('label')
            ->paginated(false)
            ->reorderable('position')
            ->reorderRecordsTriggerAction(fn (Action $action): Action => $action->hidden())
            ->emptyStateHeading($this->emptyHeading());
    }

    #[Unexposed]
    public function getBreadcrumbs(): array
    {
        return [$this->settingsUrl() => __('Retour aux paramètres')];
    }

    /** @param list<int|string> $order */
    #[Exposed]
    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        abort_unless(static::canAccess(), 403);

        try {
            $saved = $this->saveOrder($order);
        } catch (Throwable $exception) {
            report($exception);
            $this->reloadCatalogue();
            Notification::make()->danger()->title(__('L’ordre n’a pas pu être enregistré'))
                ->body(__('Le catalogue affiche l’ordre actuellement enregistré.'))->send();

            return;
        }

        $this->reloadCatalogue();

        if ($saved) {
            Notification::make()->success()->title($this->savedTitle())->send();

            return;
        }

        Notification::make()->warning()->title(__('Le catalogue a changé'))
            ->body(__('La liste a été rechargée. Vous pouvez effectuer le déplacement à nouveau.'))->send();
    }

    private function reloadCatalogue(): void
    {
        $this->catalogueIds = $this->catalogueQuery()->pluck('id')
            ->map(strval(...))->all();
        $this->flushCachedTableRecords();
    }

    abstract protected function catalogueQuery(): Builder;

    abstract protected function columnLabel(): string;

    abstract protected function emptyHeading(): string;

    abstract protected function settingsUrl(): string;

    abstract protected function savedTitle(): string;

    abstract protected function saveOrder(array $order): bool;
}
