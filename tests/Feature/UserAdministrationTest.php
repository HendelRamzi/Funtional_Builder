<?php

namespace Tests\Feature;

use Althinect\FilamentSpatieRolesPermissions\Resources\PermissionResource\Pages\ListPermissions;
use Althinect\FilamentSpatieRolesPermissions\Resources\RoleResource;
use Althinect\FilamentSpatieRolesPermissions\Resources\RoleResource\Pages\CreateRole;
use Althinect\FilamentSpatieRolesPermissions\Resources\RoleResource\Pages\ListRoles;
use App\Models\User;
use App\Modules\AccessControl\Application\SaveUser;
use App\Modules\AccessControl\Domain\ApplicationRole;
use App\Modules\AccessControl\Presentation\Filament\Resources\Users\Pages\CreateUser;
use App\Modules\AccessControl\Presentation\Filament\Resources\Users\Pages\ListUsers;
use App\Modules\FunctionalDocuments\Application\AssignDocumentEngineers;
use App\Modules\FunctionalDocuments\Application\CreateFunctionalDocument;
use App\Modules\FunctionalDocuments\Application\RevisionWorkflow;
use App\Modules\Projects\Application\SaveProject;
use App\Modules\Projects\Application\StartProduction;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Field;
use Filament\Notifications\DatabaseNotification;
use Filament\Schemas\Components\Section;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Administration Filament native, plugin Spatie et prevention de l'elevation de droits. */
class UserAdministrationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_super_admin_can_use_plugin_and_create_a_user_with_selected_roles(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin);
        Livewire::test(ListRoles::class)->assertSuccessful();
        Livewire::test(CreateRole::class)->assertSuccessful();
        Livewire::test(ListPermissions::class)->assertSuccessful();
        Livewire::test(CreateUser::class)->fillForm(['name' => 'Chef test', 'email' => 'chef@example.test', 'password' => 'test-password-123', 'role_names' => [ApplicationRole::ProjectManager->value], 'is_active' => true])->call('create')->assertHasNoErrors();
        $user = User::where('email', 'chef@example.test')->firstOrFail();
        $this->assertTrue($user->hasRole(ApplicationRole::ProjectManager->value));
        $this->assertTrue(Hash::check('test-password-123', $user->password));
    }

    public function test_project_manager_can_create_an_engineer_but_cannot_grant_privileged_roles(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $manager = User::factory()->projectManager()->create();
        $this->actingAs($manager);
        Livewire::test(CreateUser::class)->fillForm(['name' => 'Ingénieur test', 'email' => 'engineer@example.test', 'password' => 'test-password-123'])->call('create')->assertHasNoErrors();
        $user = User::where('email', 'engineer@example.test')->firstOrFail();
        $this->assertTrue($user->hasRole(ApplicationRole::Engineer->value));
        $this->assertSame($manager->id, $user->created_by);
        $this->expectException(HttpException::class);
        app(SaveUser::class)->handle($manager, ['name' => 'Injection', 'email' => 'injection@example.test', 'password' => 'test-password-123', 'role_names' => [ApplicationRole::SuperAdmin->value]]);
    }

    public function test_non_admin_users_cannot_open_role_management(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->projectManager()->create());
        $this->get(RoleResource::getUrl('index'))->assertForbidden();
    }

    public function test_user_list_does_not_expose_users_of_other_managers(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $manager = User::factory()->projectManager()->create();
        $this->actingAs($manager);
        $own = User::factory()->engineer()->create(['created_by' => $manager->id]);
        $hidden = User::factory()->engineer()->create();
        Livewire::test(ListUsers::class)->assertCanSeeTableRecords([$own])->assertCanNotSeeTableRecords([$hidden, $manager]);
    }

    public function test_project_requires_an_active_project_manager(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $engineer = User::factory()->engineer()->create();
        $this->expectException(ValidationException::class);
        app(SaveProject::class)->handle($admin, ['name' => 'Projet', 'code' => 'P01', 'project_manager_id' => $engineer->id]);
    }

    public function test_bootstrap_only_promotes_the_explicit_existing_account(): void
    {
        $chosen = User::factory()->create(['email' => 'admin@admin.com']);
        $ordinary = User::factory()->create();
        $this->artisan('access:bootstrap-admin', ['email' => 'admin@admin.com'])->assertSuccessful();
        $this->assertTrue($chosen->fresh()->isSuperAdmin());
        $this->assertSame(0, $ordinary->roles()->count());
        $this->artisan('access:bootstrap-admin', ['email' => 'missing@example.test'])->assertFailed();
        $this->assertDatabaseCount('users', 2);
    }

    public function test_replacing_project_manager_reassigns_pending_requests_and_notifies_the_new_manager(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $admin = User::factory()->superAdmin()->create();
        $old = User::factory()->projectManager()->create();
        $new = User::factory()->projectManager()->create();
        $engineer = User::factory()->engineer()->create();
        $project = Project::factory()->create(['project_manager_id' => $old->id]);
        $document = app(CreateFunctionalDocument::class)->handle($old, $project->id, 'Fonctionnel');
        app(AssignDocumentEngineers::class)->handle($document, $old, [$engineer->id]);
        app(StartProduction::class)->handle($project, $old);
        $revision = app(RevisionWorkflow::class)->start($document, $engineer);
        $request = app(RevisionWorkflow::class)->submit($revision, $engineer, 'Révision prête à publier.');
        $project->load('manager');
        Notification::fake([DatabaseNotification::class]);
        app(SaveProject::class)->handle($admin, ['name' => $project->name, 'code' => $project->code, 'project_manager_id' => $new->id], $project);
        $this->assertSame($new->id, $request->fresh()->assignee_id);
        $this->assertFalse($old->can('approve', $request));
        $this->assertTrue($new->can('approve', $request));
        $this->assertDatabaseHas('request_events', ['request_id' => $request->id, 'event' => 'reassigned']);
        Notification::assertSentTo($new, DatabaseNotification::class);
    }

    public function test_role_creation_uses_checkboxes_and_saves_exactly_the_selected_permissions(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->superAdmin()->create());
        $view = Permission::findByName('documents.view', 'web');
        $comment = Permission::findByName('comments.write', 'web');
        $project = Permission::findByName('projects.view', 'web');
        $user = Permission::findByName('users.view', 'web');
        $revision = Permission::findByName('revisions.view', 'web');

        $this->get(RoleResource::getUrl('create'))->assertOk();
        Livewire::test(\App\Modules\AccessControl\Presentation\Filament\Resources\Roles\Pages\CreateRole::class)
            ->assertSee('Projets')->assertSee('Utilisateurs')->assertSee('Révisions')
            ->assertFormFieldExists('permissions_documents', fn (Field $field): bool => $field instanceof CheckboxList && ($field->getColumns()['lg'] ?? null) === 4)
            ->fillForm(['name' => 'Lecteur test', 'guard_name' => 'web', 'permissions_documents' => [$view->id], 'permissions_comments' => [$comment->id], 'permissions_projects' => [$project->id], 'permissions_users' => [$user->id], 'permissions_revisions' => [$revision->id]])
            ->call('create')->assertHasNoErrors();
        $role = Role::findByName('Lecteur test', 'web');
        $this->assertSame(['comments.write', 'documents.view', 'projects.view', 'revisions.view', 'users.view'], $role->permissions()->orderBy('name')->pluck('name')->all());
    }

    public function test_role_creation_has_one_section_with_all_permission_domains(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->superAdmin()->create());
        $page = Livewire::test(\App\Modules\AccessControl\Presentation\Filament\Resources\Roles\Pages\CreateRole::class)
            ->assertSuccessful()->assertSee('Types d’équipements')->assertSee('Rubriques');
        $sections = array_filter($page->instance()->form->getFlatComponents(withHidden: true), fn ($component): bool => $component instanceof Section);
        $this->assertCount(1, $sections);
    }
}
