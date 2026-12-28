<?php

use App\Modules\Membership\Http\Controllers\TripMemberController;
use Illuminate\Support\Facades\Route;

Route::prefix('trips/{trip}/members')
    ->middleware(['auth:sanctum', 'account.active'])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('/', [TripMemberController::class, 'index']);
        Route::patch('/{member}', [TripMemberController::class, 'update']);
        Route::delete('/{member}', [TripMemberController::class, 'destroy']);
    });
