<?php

use App\Modules\Users\Http\Controllers\PasswordController;
use App\Modules\Users\Http\Controllers\PreferencesController;
use App\Modules\Users\Http\Controllers\ProfileController;
use App\Modules\Users\Http\Controllers\ProfilePhotoController;
use Illuminate\Support\Facades\Route;

Route::prefix('users')->middleware(['auth:sanctum', 'account.active'])->group(function (): void {
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    Route::post('/profile/photo', [ProfilePhotoController::class, 'store']);
    Route::delete('/profile/photo', [ProfilePhotoController::class, 'destroy']);
    Route::put('/preferences', [PreferencesController::class, 'update']);
    Route::put('/password', [PasswordController::class, 'update']);
});
