<?php

namespace App\Modules\ContentConfiguration\Application;

use App\Models\User;
use App\Modules\AccessControl\Domain\AccessPermission;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final class ReorderRubricCatalogue
{
    /** @param list<string> $expectedIds */
    public function handle(User $actor, array $expectedIds, array $requestedIds): bool
    {
        Gate::forUser($actor)->authorize(AccessPermission::RubricsReorder->value);

        $data = Validator::make(['order' => $requestedIds], [
            'order' => ['present', 'array', 'list'],
            'order.*' => ['required', 'integer', 'distinct', 'min:1'],
        ])->validate();

        $ids = array_map(strval(...), $data['order']);

        return DB::transaction(function () use ($expectedIds, $ids): bool {
            $rubrics = Rubric::lockCatalogue();
            $currentIds = $rubrics->sortBy([['position', 'asc'], ['id', 'asc']])->values()->modelKeys();
            $currentIds = array_map(strval(...), $currentIds);

            if ($currentIds !== $expectedIds || count($ids) !== count($currentIds) || array_diff($ids, $currentIds) !== []) {
                return false;
            }

            $byId = $rubrics->keyBy('id');
            foreach ($ids as $index => $id) {
                $position = $index + 1;
                if ($byId[$id]->position !== $position) {
                    Rubric::query()->whereKey($id)->update(['position' => $position]);
                }
            }

            return true;
        }, 3);
    }
}
