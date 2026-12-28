<?php

use Illuminate\Support\Facades\Route;

Route::prefix('media')->middleware('auth:sanctum')->group(function (): void {
    // Phase 9: media upload and retrieval endpoints.
});
