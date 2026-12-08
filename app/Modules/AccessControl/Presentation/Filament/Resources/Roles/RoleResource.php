<?php

namespace App\Modules\AccessControl\Presentation\Filament\Resources\Roles;

use Althinect\FilamentSpatieRolesPermissions\Resources\RoleResource as SpatieRoleResource;

/** Conserve les ecrans du package et specialise uniquement sa page de creation. */
class RoleResource extends SpatieRoleResource
{
    public static function getPages(): array
    {
        $pages = parent::getPages();
        if (isset($pages['create'])) {
            $pages['create'] = Pages\CreateRole::route('/create');
        }

        return $pages;
    }
}
