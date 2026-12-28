<?php

use App\Modules\Trips\Http\Controllers\TripController;
use App\Modules\Trips\Http\Controllers\TripStatusController;
use Illuminate\Support\Facades\Route;

Route::prefix('trips')->middleware(['auth:sanctum', 'account.active'])->group(function (): void {
    Route::get('/', [TripController::class, 'index']);
    Route::post('/', [TripController::class, 'store']);
    Route::get('/{trip}', [TripController::class, 'show']);
    Route::patch('/{trip}', [TripController::class, 'update']);
    Route::delete('/{trip}', [TripController::class, 'destroy']);
    Route::patch('/{trip}/status', TripStatusController::class);
});
