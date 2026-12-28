<?php

use Illuminate\Support\Facades\Route;

Route::prefix('trips/{trip}/activity')->middleware('auth:sanctum')->group(function (): void {
    // Phase 11: trip activity and audit endpoints.
});
