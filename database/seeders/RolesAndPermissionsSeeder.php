<?php

namespace Database\Seeders;

use App\Modules\AccessControl\Domain\AccessPermission;
use App\Modules\AccessControl\Domain\ApplicationRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Initialisation idempotente ; aucun utilisateur ne recoit de role implicitement. */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (AccessPermission::allNames() as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $engineer = [AccessPermission::PanelAccess, AccessPermission::ProjectsView, AccessPermission::DocumentsView, AccessPermission::DocumentsUpdate, AccessPermission::RevisionsView, AccessPermission::RevisionsCreate, AccessPermission::RevisionsUpdate, AccessPermission::PublishDevelopment, AccessPermission::RequestPublication, AccessPermission::RequestsView, AccessPermission::CommentsWrite];
        $manager = [...$engineer, AccessPermission::ProjectsUpdate, AccessPermission::ProjectsProduction, AccessPermission::DocumentsCreate, AccessPermission::DocumentsAssign, AccessPermission::PublishProduction, AccessPermission::RequestsDecide, AccessPermission::UsersView, AccessPermission::UsersCreate];
        foreach ([[ApplicationRole::ProjectManager, $manager], [ApplicationRole::Engineer, [...$engineer, AccessPermission::RubricsReorder]]] as [$role, $abilities]) {
            $record = Role::findOrCreate($role->value, 'web');
            // Les reglages deja effectues dans l'interface ne sont pas ecrases par une nouvelle initialisation.
            if ($record->wasRecentlyCreated) {
                $record->givePermissionTo(array_map(fn (AccessPermission $ability): string => $ability->value, $abilities));
            }
        }
        Role::findOrCreate(ApplicationRole::SuperAdmin->value, 'web')->givePermissionTo(AccessPermission::allNames());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
