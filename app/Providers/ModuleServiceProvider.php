<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $modulesPath = app_path('Modules');

        if (! is_dir($modulesPath)) {
            return;
        }

        // Reject malformed ids at the router; PostgreSQL would raise an error for them.
        foreach (['trip', 'member', 'invitation', 'tripPlace', 'itineraryDay', 'itineraryItem', 'album', 'mediaItem'] as $parameter) {
            Route::pattern($parameter, '[0-9]{1,18}');
        }

        foreach (glob($modulesPath.'/*/routes.php') ?: [] as $routeFile) {
            Route::middleware('api')
                ->prefix('api/v1')
                ->group($routeFile);
        }
    }
}
