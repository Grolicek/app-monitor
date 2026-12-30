<?php

declare(strict_types=1);

use App\Modules\Updates\Http\UpdatesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'administrator'])->prefix('api/v1/system/updates')->group(function (): void {
    Route::get('/', [UpdatesController::class, 'show']);
    Route::post('check', [UpdatesController::class, 'check'])->middleware('throttle:20,1');
    Route::post('install', [UpdatesController::class, 'install'])->middleware('throttle:20,1');
    Route::delete('run', [UpdatesController::class, 'cancel']);
});
