<?php

namespace App\Providers;

use App\Modules\FunctionalDocuments\Application\Policies\FunctionalDocumentPolicy;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use App\Modules\Projects\Application\Policies\ProjectPolicy;
use App\Modules\Projects\Infrastructure\Eloquent\Project;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(FunctionalDocument::class, FunctionalDocumentPolicy::class);
    }
}
