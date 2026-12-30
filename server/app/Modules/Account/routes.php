<?php

declare(strict_types=1);

use App\Modules\Account\Http\InvitationController;
use App\Modules\Account\Http\OidcController;
use App\Modules\Account\Http\SessionController;
use App\Modules\Account\Http\SetupController;
use Illuminate\Support\Facades\Route;

Route::middleware('web')->group(function (): void {
    Route::prefix('api/v1')->group(function (): void {
        Route::get('session', SessionController::class);

        Route::post('setup', SetupController::class)->middleware('throttle:setup');

        Route::middleware(['signed:relative', 'throttle:setup'])->whereNumber('membership')->group(function (): void {
            Route::get('invitations/{membership}', [InvitationController::class, 'show'])->name('invitations.show');
            Route::post('invitations/{membership}', [InvitationController::class, 'accept']);
        });
    });

    Route::middleware(['guest', 'throttle:setup'])->group(function (): void {
        Route::get('auth/oidc/redirect', [OidcController::class, 'redirect']);
        Route::get('auth/oidc/callback', [OidcController::class, 'callback'])->name('oidc.callback');
    });
});
