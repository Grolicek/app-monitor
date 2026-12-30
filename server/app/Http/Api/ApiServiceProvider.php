<?php

declare(strict_types=1);

namespace App\Http\Api;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class ApiServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware(['web', 'auth', 'workspace'])
            ->prefix('api/v1/workspaces/{workspace}')
            ->group(__DIR__.'/routes.php');
    }
}
