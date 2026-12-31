<?php

use App\Modules\Media\Http\Controllers\MediaController;
use App\Modules\Media\Http\Controllers\MediaFileController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::prefix('trips/{trip}')
    ->middleware(['auth:sanctum', 'account.active'])
    ->scopeBindings()
    ->controller(MediaController::class)
    ->group(function (): void {
        Route::get('/media', 'index');
        Route::get('/media/{mediaItem}', 'show');
        Route::delete('/media/{mediaItem}', 'destroy');
        // One file per request, so each has its own progress, error and retry.
        Route::post('/albums/{album}/media', 'store')
            ->middleware('throttle:uploads')
            ->withoutMiddleware('throttle:api');
    });

// The signature replaces the login. One page of a gallery loads dozens of these, so they skip
// the session and the general rate limit.
Route::get('media/{mediaItem}/{variant}', MediaFileController::class)
    ->whereIn('variant', ['original', 'thumbnail'])
    ->middleware(['signed', 'throttle:media-files'])
    ->withoutMiddleware(['throttle:api', EnsureFrontendRequestsAreStateful::class])
    ->name('media.file');
