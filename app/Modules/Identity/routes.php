<?php

use App\Modules\Identity\Http\Controllers\ForgotPasswordController;
use App\Modules\Identity\Http\Controllers\LoginController;
use App\Modules\Identity\Http\Controllers\LogoutController;
use App\Modules\Identity\Http\Controllers\MeController;
use App\Modules\Identity\Http\Controllers\RegisterController;
use App\Modules\Identity\Http\Controllers\ResetPasswordController;
use App\Modules\Identity\Http\Controllers\VerificationNotificationController;
use App\Modules\Identity\Http\Controllers\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('/register', RegisterController::class)->middleware('throttle:10,1');
    Route::post('/login', LoginController::class)->middleware('throttle:10,1');
    Route::post('/forgot-password', ForgotPasswordController::class)->middleware('throttle:6,1');
    Route::post('/reset-password', ResetPasswordController::class)->middleware('throttle:6,1');

    Route::get('/email/verify/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/logout', LogoutController::class);

        Route::middleware('account.active')->group(function (): void {
            Route::get('/me', MeController::class);
            Route::post('/email/verification-notification', VerificationNotificationController::class)
                ->middleware('throttle:6,1');
        });
    });
});
