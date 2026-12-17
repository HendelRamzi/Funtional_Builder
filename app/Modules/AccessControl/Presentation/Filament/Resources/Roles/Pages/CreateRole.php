<?php

namespace App\Modules\AccessControl\Presentation\Filament\Resources\Roles\Pages;

use Althinect\FilamentSpatieRolesPermissions\Resources\RoleResource\Pages\CreateRole as SpatieCreateRole;
use App\Modules\AccessControl\Domain\AccessPermission;
use App\Modules\AccessControl\Presentation\Filament\Resources\Roles\RoleResource;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Reutilise la creation native, avec des permissions regroupees par domaine. */
class CreateRole extends SpatieCreateRole
{
    protected static string $resource = RoleResource::class;

    protected Width|string|null $maxContentWidth = Width::Full;

    public function form(Schema $schema): Schema
    {
        $schema = parent::form($schema)->columns(1);
        $components = $this->replacePermissionSelect($schema->getComponents(withHidden: true));
        foreach ($components as $component) {
            if ($component instanceof Component) {
                $component->columnSpanFull();
            }
        }

        return $schema->components($components);
    }

    /** Remplace le select natif sans recopier les autres champs ni la sauvegarde du package. */
    private function replacePermissionSelect(array $components): array
    {
        foreach ($components as $key => $component) {
            if ($component instanceof Select && $component->getName() === 'permissions') {
                $components[$key] = Group::make($this->permissionGroups())
                    ->visible(config('filament-spatie-roles-permissions.should_show_permissions_for_roles', true))
                    ->columnSpanFull();

                continue;
            }
            if ($component instanceof Component) {
                $children = $component->getDefaultChildComponents();
                if (is_array($children) && $children !== []) {
                    $component->schema($this->replacePermissionSelect($children));
                }
            }
        }

        return $components;
    }

    /** Le prefixe des permissions determine le domaine ; les nouveaux domaines restent affichables. */
    private function permissionGroups(): array
    {
        $labels = [
            ...AccessPermission::resourceLabels(),
            'comments' => __('Commentaires'),
            'catalogue' => __('Administration du catalogue'),
            'panel' => __('Accès à l’application'),
            'prototype' => 'Prototype',
            'other' => __('Autres permissions'),
        ];
        $guard = config('filament-spatie-roles-permissions.default_guard_name') ?? 'web';
        $permissionModel = config('permission.models.permission');
        $groups = $permissionModel::query()->where('guard_name', $guard)->orderBy('name')->get(['id', 'name'])
            ->groupBy(fn ($permission): string => str_contains($permission->name, '.') ? Str::before($permission->name, '.') : 'other');
        $fields = [];
        foreach (array_unique([...array_keys($labels), ...$groups->keys()->all()]) as $scope) {
            if (! $groups->has($scope)) {
                continue;
            }
            $ids = $groups[$scope]->modelKeys();
            $fieldName = 'permissions_'.(preg_match('/^[a-z][a-z0-9_]*$/', $scope) ? $scope : hash('sha256', $scope));
            $fields[] = CheckboxList::make($fieldName)
                ->label($labels[$scope] ?? Str::headline($scope))
                // Chaque liste ne peut retirer que les permissions de son propre domaine.
                ->relationship('permissions', 'name', modifyQueryUsing: fn (Builder $query): Builder => $query
                    ->where($query->qualifyColumn('guard_name'), $guard)
                    ->whereIn($query->qualifyColumn('id'), $ids)
                    ->orderBy('name'))
                ->searchable()
                ->bulkToggleable()
                ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                ->columnSpanFull();
        }

        return $fields;
    }
}
