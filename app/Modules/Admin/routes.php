<?php

use Illuminate\Support\Facades\Route;

Route::prefix('admin')->middleware('auth:sanctum')->group(function (): void {
    // Phase 12: platform administration endpoints.
});
