<?php

use App\Modules\Maps\Http\Controllers\ItineraryDayRouteController;
use Illuminate\Support\Facades\Route;

Route::get('trips/{trip}/itinerary/days/{itineraryDay}/route', ItineraryDayRouteController::class)
    ->middleware(['auth:sanctum', 'account.active', 'throttle:routes'])
    ->scopeBindings();
