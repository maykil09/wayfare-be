<?php

use Illuminate\Support\Facades\Route;

Route::prefix('notifications')->middleware('auth:sanctum')->group(function (): void {
    // Phase 10: notification endpoints.
});
