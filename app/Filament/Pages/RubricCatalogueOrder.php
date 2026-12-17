<?php

namespace App\Filament\Pages;

use App\Modules\ContentConfiguration\Application\ReorderRubricCatalogue;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;
use Throwable;

class RubricCatalogueOrder extends Page implements HasTable
{
    use InteractsWithTable;

    protected ?string $subheading = 'Glissez les rubriques pour changer leur ordre.';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.rubric-catalogue-order';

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
            ->query(Rubric::query()->inCatalogueOrder())
            ->columns([TextColumn::make('label')->label(__('Rubrique'))])
            ->recordTitleAttribute('label')
            ->paginated(false)
            ->reorderable('position')
            ->reorderRecordsTriggerAction(fn (Action $action): Action => $action->hidden())
            ->emptyStateHeading(__('Aucune rubrique dans le catalogue'));
    }

    #[Unexposed]
    public function getBreadcrumbs(): array
    {
        return [Settings::getUrl() => __('Retour aux paramètres')];
    }

    /** @param list<int|string> $order */
    #[Exposed]
    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        abort_unless(static::canAccess(), 403);

        try {
            $saved = app(ReorderRubricCatalogue::class)->handle(auth()->user(), $this->catalogueIds, $order);
        } catch (Throwable $exception) {
            report($exception);
            $this->reloadCatalogue();
            Notification::make()->danger()->title(__('L’ordre n’a pas pu être enregistré'))
                ->body(__('Le catalogue affiche l’ordre actuellement enregistré.'))->send();

            return;
        }

        $this->reloadCatalogue();

        if ($saved) {
            Notification::make()->success()->title(__('Ordre des rubriques enregistré'))->send();

            return;
        }

        Notification::make()->warning()->title(__('Le catalogue a changé'))
            ->body(__('La liste a été rechargée. Vous pouvez effectuer le déplacement à nouveau.'))->send();
    }

    private function reloadCatalogue(): void
    {
        $this->catalogueIds = Rubric::query()->inCatalogueOrder()->pluck('id')
            ->map(strval(...))->all();
        $this->flushCachedTableRecords();
    }

    public function getTitle(): string|Htmlable
    {
        return __('Ordre des rubriques');
    }
}
