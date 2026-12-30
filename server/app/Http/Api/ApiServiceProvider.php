<?php

declare(strict_types=1);

namespace App\Http\Api;

use App\Http\Api\Support\Access;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class ApiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Access::class, fn (Application $app): Access => Access::of($app->make('request')));
    }

    public function boot(): void
    {
        Route::middleware(['web', 'auth', 'workspace'])
            ->prefix('api/v1/workspaces/{workspace}')
            ->group(__DIR__.'/routes.php');
    }
}
