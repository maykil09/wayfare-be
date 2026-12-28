<?php

use App\Modules\Suggestions\Http\Controllers\PlaceRankingController;
use App\Modules\Suggestions\Http\Controllers\VoteController;
use Illuminate\Support\Facades\Route;

// A suggestion is a trip place with the "suggested" status; the Places module manages those.
Route::prefix('trips/{trip}/places')
    ->middleware(['auth:sanctum', 'account.active'])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('/ranking', PlaceRankingController::class);
        Route::put('/{tripPlace}/vote', [VoteController::class, 'update']);
        Route::delete('/{tripPlace}/vote', [VoteController::class, 'destroy']);
    });
