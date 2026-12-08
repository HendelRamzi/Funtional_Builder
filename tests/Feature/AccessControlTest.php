<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AccessControl\Application\AccessScope;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Matrice des droits et perimetres controles cote serveur. */
class AccessControlTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_roles_are_seeded_idempotently_without_granting_rights_to_existing_users(): void
    {
        $ordinary = User::factory()->create();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->assertSame(3, Role::count());
        $this->assertGreaterThan(0, Permission::count());
        $this->assertFalse($ordinary->can('panel.access'));
        $this->assertSame(0, $ordinary->roles()->count());
    }

    public function test_engineers_only_see_assigned_documents_and_their_project_context(): void
    {
        $manager = User::factory()->projectManager()->create();
        $engineer = User::factory()->engineer()->create();
        $project = Project::factory()->create(['project_manager_id' => $manager->id]);
        $assigned = FunctionalDocument::factory()->create(['project_id' => $project->id]);
        $hidden = FunctionalDocument::factory()->create(['project_id' => $project->id]);
        $assigned->engineers()->attach($engineer, ['assigned_by' => $manager->id]);
        $gate = Gate::forUser($engineer);
        $this->assertTrue($gate->allows('view', $assigned));
        $this->assertFalse($gate->allows('view', $hidden));
        $this->assertTrue($gate->allows('view', $project));
        $this->assertFalse($gate->allows('update', $project));
        $this->assertFalse($gate->allows('create', FunctionalDocument::class));
        $this->assertSame([$assigned->id], app(AccessScope::class)->documents(FunctionalDocument::query(), $engineer)->pluck('id')->all());
    }

    public function test_project_managers_cannot_manage_another_managers_project(): void
    {
        $manager = User::factory()->projectManager()->create();
        $other = User::factory()->projectManager()->create();
        $own = Project::factory()->create(['project_manager_id' => $manager->id]);
        $foreign = Project::factory()->create(['project_manager_id' => $other->id]);
        $this->assertTrue(Gate::forUser($manager)->allows('startProduction', $own));
        $this->assertFalse(Gate::forUser($manager)->allows('startProduction', $foreign));
        $this->assertFalse(Gate::forUser($manager)->allows('viewAny', Role::class));
    }

    public function test_inactive_accounts_are_denied_even_with_super_admin_role_or_direct_permissions(): void
    {
        $admin = User::factory()->superAdmin()->create(['is_active' => false]);
        $admin->givePermissionTo('panel.access');
        $this->assertFalse($admin->can('panel.access'));
        $this->assertFalse($admin->can('viewAny', Role::class));
        $this->assertFalse($admin->canAccessPanel(Filament::getPanel('admin')));
    }

    public function test_all_resources_have_the_complete_permission_catalogue_without_granting_future_actions_to_engineers(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $scopes = ['projects', 'users', 'documents', 'revisions', 'requests', 'equipment-types', 'rubrics', 'roles', 'permissions', 'words'];
        $actions = ['view-any', 'view', 'create', 'update', 'delete', 'delete-any', 'restore', 'restore-any', 'force-delete', 'force-delete-any', 'replicate', 'reorder'];
        $available = Permission::where('guard_name', 'web')->pluck('name')->all();
        foreach ($scopes as $scope) {
            foreach ($actions as $action) {
                $this->assertContains($scope.'.'.$action, $available);
            }
        }
        $engineer = Role::findByName('Ingénieur', 'web');
        $this->assertFalse($engineer->hasPermissionTo('documents.delete'));
        $this->assertTrue(Role::findByName('Super Admin', 'web')->hasPermissionTo('documents.delete'));
        $this->assertTrue(Role::findByName('Super Admin', 'web')->hasPermissionTo('permissions.force-delete-any'));
    }

    public function test_reseeding_preserves_customized_role_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $manager = Role::findByName('Chef de projet', 'web');
        $manager->givePermissionTo('rubrics.view');
        $manager->revokePermissionTo('users.create');

        $this->seed(RolesAndPermissionsSeeder::class);

        $manager = $manager->fresh();
        $this->assertTrue($manager->hasPermissionTo('rubrics.view'));
        $this->assertFalse($manager->hasPermissionTo('users.create'));
    }
}
