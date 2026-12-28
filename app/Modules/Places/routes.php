<?php

use App\Modules\Places\Http\Controllers\PlaceSearchController;
use App\Modules\Places\Http\Controllers\TripPlaceController;
use Illuminate\Support\Facades\Route;

Route::get('places/search', PlaceSearchController::class)
    ->middleware(['auth:sanctum', 'account.active', 'throttle:places'])
    ->withoutMiddleware('throttle:api');

Route::prefix('trips/{trip}/places')
    ->middleware(['auth:sanctum', 'account.active'])
    ->scopeBindings()
    ->controller(TripPlaceController::class)
    ->group(function (): void {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::patch('/{tripPlace}', 'update');
        Route::delete('/{tripPlace}', 'destroy');
    });
