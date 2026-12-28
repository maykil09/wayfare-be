<?php

use App\Modules\Invitations\Http\Controllers\InvitationResponseController;
use App\Modules\Invitations\Http\Controllers\ReceivedInvitationController;
use App\Modules\Invitations\Http\Controllers\TripInvitationController;
use Illuminate\Support\Facades\Route;

// Host side.
Route::prefix('trips/{trip}/invitations')
    ->middleware(['auth:sanctum', 'account.active'])
    ->scopeBindings()
    ->group(function (): void {
        Route::get('/', [TripInvitationController::class, 'index']);
        Route::post('/', [TripInvitationController::class, 'store'])->middleware('throttle:20,1');
        Route::post('/{invitation}/resend', [TripInvitationController::class, 'resend'])->middleware('throttle:20,1');
        Route::delete('/{invitation}', [TripInvitationController::class, 'destroy']);
    });

// Invitee side.
Route::prefix('invitations')->group(function (): void {
    Route::middleware(['auth:sanctum', 'account.active'])->group(function (): void {
        Route::get('/', [ReceivedInvitationController::class, 'index']);
        Route::post('/received/{invitation}/accept', [ReceivedInvitationController::class, 'accept']);
        Route::post('/received/{invitation}/reject', [ReceivedInvitationController::class, 'reject']);

        Route::post('/{token}/accept', [InvitationResponseController::class, 'accept'])->where('token', '[A-Za-z0-9]{64}');
        Route::post('/{token}/reject', [InvitationResponseController::class, 'reject'])->where('token', '[A-Za-z0-9]{64}');
    });

    // Public: invitees may open the link before they have an account.
    Route::get('/{token}', [InvitationResponseController::class, 'show'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->middleware('throttle:30,1');
});
