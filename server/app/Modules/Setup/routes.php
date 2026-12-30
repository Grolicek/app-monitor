<?php

declare(strict_types=1);

use App\Modules\Setup\Http\SetupCodeController;
use App\Modules\Setup\Http\SetupController;
use App\Modules\Setup\Reach\AddressProofController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->group(function (): void {
    Route::get('address-proof/{nonce}', AddressProofController::class)->where('nonce', '[0-9a-f]{32}')->middleware('throttle:address-proof');

    Route::middleware('web')->group(function (): void {
        Route::get('setup', [SetupCodeController::class, 'show'])->middleware('throttle:setup-page');
        Route::post('setup/code', [SetupCodeController::class, 'store'])->middleware('throttle:setup-code');
    });

    Route::middleware(['web', 'auth', 'administrator'])->prefix('system/setup')->group(function (): void {
        Route::get('/', [SetupController::class, 'show']);
        Route::get('suggestions', [SetupController::class, 'suggestions'])->middleware('throttle:setup-lookups');
        Route::post('finish', [SetupController::class, 'finish']);
        Route::patch('{step}', [SetupController::class, 'update']);
        Route::get('{step}/check', [SetupController::class, 'check'])->middleware('throttle:setup-lookups');
    });
});
