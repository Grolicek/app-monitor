<?php

declare(strict_types=1);

use App\Modules\System\Http\AuditController;
use App\Modules\System\Http\SettingsController;
use App\Modules\System\Http\StatusController;
use App\Modules\System\Http\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'administrator'])->prefix('api/v1/system')->group(function (): void {
    Route::get('settings', [SettingsController::class, 'index']);
    Route::get('settings/{section}', [SettingsController::class, 'show']);
    Route::put('settings/{section}', [SettingsController::class, 'update']);
    Route::delete('settings/{section}', [SettingsController::class, 'destroy']);
    Route::post('settings/{section}/test', [SettingsController::class, 'test'])->middleware('throttle:20,1');

    Route::get('status', StatusController::class);

    Route::get('workspaces', [WorkspaceController::class, 'index']);
    Route::post('workspaces', [WorkspaceController::class, 'store']);
    Route::post('workspaces/{id}/join', [WorkspaceController::class, 'join'])->whereNumber('id');

    Route::get('audit', [AuditController::class, 'system']);
});
