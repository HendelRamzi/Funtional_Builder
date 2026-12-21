<?php

namespace App\Modules\FunctionalDocuments\Application;

use App\Models\User;
use App\Modules\AccessControl\Domain\AccessPermission;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentSectionType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final class ReorderSectionCatalogue
{
    /** @param list<string> $expectedIds */
    public function handle(User $actor, array $expectedIds, array $requestedIds): bool
    {
        Gate::forUser($actor)->authorize(AccessPermission::RubricsReorder->value);

        $data = Validator::make(['order' => $requestedIds], [
            'order' => ['present', 'array', 'list'],
            'order.*' => ['required', 'integer', 'distinct', 'min:1'],
        ])->validate();
        $order = array_map(strval(...), $data['order']);

        return DB::transaction(function () use ($expectedIds, $order): bool {
            $sections = DocumentSectionType::withTrashed()->inCatalogueOrder()->lockForUpdate()->get();
            $activeIds = array_map(strval(...), $sections->reject->trashed()->values()->modelKeys());

            if ($activeIds !== $expectedIds || count($order) !== count($activeIds) || array_diff($order, $activeIds) !== []) {
                return false;
            }

            // Les sections retirées gardent leur place si elles sont restaurées.
            $next = 0;
            $byId = $sections->keyBy('id');
            foreach ($sections as $index => $section) {
                $section = $section->trashed() ? $section : $byId[$order[$next++]];
                if ($section->position !== $index + 1) {
                    $section->position = $index + 1;
                    $section->save();
                }
            }

            return true;
        }, 3);
    }
}
