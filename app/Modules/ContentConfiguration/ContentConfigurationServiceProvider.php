<?php

namespace App\Modules\ContentConfiguration;

use App\Modules\ContentConfiguration\Presentation\Livewire\RubricForm;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/** Point d’entrée du module ; aucune dépendance aux documents ou à leurs révisions. */
class ContentConfigurationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/Presentation/Views', 'content-configuration');
        Livewire::component('content-configuration.rubric-form', RubricForm::class);
    }
}
