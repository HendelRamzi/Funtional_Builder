<?php

namespace App\Modules\FunctionalDocuments\Presentation\Filament;

use App\Modules\AccessControl\Application\AccessScope;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Carbon;

final class DocumentTableFilters
{
    private const array PERIODS = [
        'week' => '7 derniers jours',
        'month' => '30 derniers jours',
        'custom' => 'Période personnalisée',
    ];

    public static function project(string $relationship): SelectFilter
    {
        return SelectFilter::make('project_id')->label(__('Projet'))->multiple()
            ->relationship($relationship, 'name', modifyQueryUsing: fn (Builder $query): Builder => app(AccessScope::class)->projects($query, auth()->user()))
            ->getOptionLabelFromRecordUsing(fn (Project $project): string => $project->name.' · '.$project->code)
            ->searchable(['name', 'code'])->preload();
    }

    public static function dates(string $name, string $label, string|Expression $column, array $dateTypes = []): Filter
    {
        return Filter::make($name)->label($label)->schema([
            ...($dateTypes === [] ? [] : [
                Select::make('date_type')->label(__('Type de date'))->options($dateTypes)
                    ->default(array_key_first($dateTypes))->selectablePlaceholder(false),
            ]),
            Select::make('period')->label($label)->options(array_map(__(...), self::PERIODS))->live(),
            DatePicker::make('from')->label(__('Du'))->visible(fn (Get $get): bool => $get('period') === 'custom'),
            DatePicker::make('until')->label(__('Au'))->visible(fn (Get $get): bool => $get('period') === 'custom')->afterOrEqual('from'),
        ])->query(function (Builder $query, array $data) use ($column, $dateTypes): Builder {
            [$from, $until] = self::dateBounds($data);
            $column = isset($dateTypes[$data['date_type'] ?? '']) ? 'document_revisions.'.$data['date_type'] : $column;

            return $query->when($from, fn (Builder $query): Builder => $query->where($column, '>=', $from))
                ->when($until, fn (Builder $query): Builder => $query->where($column, '<', $until));
        })->indicateUsing(function (array $data) use ($dateTypes, $label): array {
            [$from, $until] = self::dateBounds($data);
            if (! $from && ! $until) {
                return [];
            }

            $label = $dateTypes[$data['date_type'] ?? ''] ?? $label;
            if (($data['period'] ?? null) !== 'custom') {
                return [Indicator::make($label.' · '.__(self::PERIODS[$data['period']]))];
            }

            $range = implode(' ', array_filter([
                $from ? __('du :date', ['date' => $from->format('d/m/Y')]) : null,
                $until ? __('au :date', ['date' => $until->copy()->subDay()->format('d/m/Y')]) : null,
            ]));

            return [Indicator::make($label.' · '.$range)];
        });
    }

    private static function dateBounds(array $data): array
    {
        return match ($data['period'] ?? null) {
            'week' => [today()->subDays(6), today()->addDay()],
            'month' => [today()->subDays(29), today()->addDay()],
            'custom' => [
                filled($data['from'] ?? null) ? Carbon::parse($data['from'])->startOfDay() : null,
                filled($data['until'] ?? null) ? Carbon::parse($data['until'])->startOfDay()->addDay() : null,
            ],
            default => [null, null],
        };
    }

    /** Le constructeur ouvre le brouillon en priorité, puis la publication en vigueur. */
    public static function displayedRevision(Builder $query, Closure $matches): Builder
    {
        return $query->where(fn (Builder $query): Builder => $query
            ->whereHas('draft', $matches)
            ->orWhere(fn (Builder $query): Builder => $query->whereDoesntHave('draft')->whereHas('currentPublishedRevision', $matches)));
    }

    public static function equipmentSearch(Builder $revision, string $pattern): Builder
    {
        return $revision->whereHas('entries', fn (Builder $entries): Builder => $entries
            ->whereRelation('element', 'kind', 'equipment')
            ->whereHas('version', function (Builder $version) use ($pattern): void {
                $grammar = $version->getQuery()->getGrammar();
                $version->whereRaw('LOWER('.$grammar->wrap('payload->tag').') LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER('.$grammar->wrap('payload->description').') LIKE ?', [$pattern]);
            }));
    }

    public static function documentState(Builder $query, ?string $state): Builder
    {
        return match ($state) {
            'draft', 'submitted' => $query->whereRelation('draft', 'status', $state),
            'published' => $query->whereDoesntHave('draft')->whereNotNull('current_published_revision_id'),
            'empty' => $query->whereDoesntHave('revisions'),
            default => $query,
        };
    }

    public static function publishedVersion(Builder $query, bool $current): Builder
    {
        return $query->where('status', 'published')->whereHas('document', fn (Builder $documents): Builder => $current
            ? $documents->whereColumn('functional_documents.current_published_revision_id', 'document_revisions.id')
            : $documents->where(fn (Builder $documents): Builder => $documents
                ->whereNull('functional_documents.current_published_revision_id')
                ->orWhereColumn('functional_documents.current_published_revision_id', '<>', 'document_revisions.id')));
    }
}
