<?php

use App\Modules\Itinerary\Http\Controllers\ItineraryController;
use App\Modules\Itinerary\Http\Controllers\ItineraryDayController;
use App\Modules\Itinerary\Http\Controllers\ItineraryItemController;
use Illuminate\Support\Facades\Route;

Route::prefix('trips/{trip}/itinerary')
    ->middleware(['auth:sanctum', 'account.active'])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('/', [ItineraryController::class, 'show']);
        Route::put('/order', [ItineraryController::class, 'reorder']);

        Route::post('/days', [ItineraryDayController::class, 'store']);
        Route::patch('/days/{itineraryDay}', [ItineraryDayController::class, 'update']);
        Route::delete('/days/{itineraryDay}', [ItineraryDayController::class, 'destroy']);

        Route::post('/days/{itineraryDay}/items', [ItineraryItemController::class, 'store']);
        Route::patch('/items/{itineraryItem}', [ItineraryItemController::class, 'update']);
        Route::delete('/items/{itineraryItem}', [ItineraryItemController::class, 'destroy']);
    });
