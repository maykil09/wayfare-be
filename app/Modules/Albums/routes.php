<?php

use Illuminate\Support\Facades\Route;

Route::prefix('albums')->middleware('auth:sanctum')->group(function (): void {
    // Phase 9: trip album endpoints.
});
