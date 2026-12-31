<?php

use App\Modules\Albums\Http\Controllers\AlbumController;
use Illuminate\Support\Facades\Route;

Route::prefix('trips/{trip}/albums')
    ->middleware(['auth:sanctum', 'account.active'])
    ->scopeBindings()
    ->controller(AlbumController::class)
    ->group(function (): void {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::patch('/{album}', 'update');
        Route::delete('/{album}', 'destroy');
    });
