<?php

use App\Modules\ContentConfiguration\ContentConfigurationServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;

return [
    AppServiceProvider::class,
    AdminPanelProvider::class,
    ContentConfigurationServiceProvider::class,
];
