<?php

namespace App\Providers;

use App\Models\User;
use App\Models\Word;
use App\Modules\AccessControl\Application\Policies\AdministrationPolicy;
use App\Modules\AccessControl\Application\Policies\CataloguePolicy;
use App\Modules\AccessControl\Application\Policies\UserPolicy;
use App\Modules\AccessControl\Application\Policies\WordPolicy;
use App\Modules\ContentConfiguration\Application\AlarmDelayText;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Equipment;
use App\Modules\ContentConfiguration\Infrastructure\Eloquent\Rubric;
use App\Modules\FunctionalDocuments\Application\Policies\DocumentRevisionPolicy;
use App\Modules\FunctionalDocuments\Application\Policies\FunctionalDocumentPolicy;
use App\Modules\FunctionalDocuments\Application\PublishRevisionRequest;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\DocumentRevision;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\Projects\Application\Policies\ProjectPolicy;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use App\Modules\Requests\Application\Policies\WorkflowRequestPolicy;
use App\Modules\Requests\Application\RequestWorkflow;
use App\Modules\Requests\Infrastructure\Eloquent\WorkflowRequest;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(RequestWorkflow::class);
        $this->app->scoped(AlarmDelayText::class);
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::morphMap(['document_revision' => DocumentRevision::class]);
        $this->app->make(RequestWorkflow::class)->register('revision.publish', PublishRevisionRequest::class);
        Gate::before(function (User $user, string $ability, array $arguments): ?bool {
            if ($ability === 'update' && ($arguments[0] ?? null) instanceof DocumentRevision && $arguments[0]->status === 'published') {
                return false;
            }
            if (! $user->is_active) {
                return false;
            }

            return $user->isSuperAdmin() ? true : null;
        });
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, AdministrationPolicy::class);
        Gate::policy(Permission::class, AdministrationPolicy::class);
        Gate::policy(Equipment::class, CataloguePolicy::class);
        Gate::policy(Rubric::class, CataloguePolicy::class);
        Gate::policy(Word::class, WordPolicy::class);
        Gate::policy(DocumentRevision::class, DocumentRevisionPolicy::class);
        Gate::policy(WorkflowRequest::class, WorkflowRequestPolicy::class);
        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(FunctionalDocument::class, FunctionalDocumentPolicy::class);
    }
}
