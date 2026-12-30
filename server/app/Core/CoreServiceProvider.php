<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Http\HostResolver;
use App\Core\Http\SystemHostResolver;
use Illuminate\Support\ServiceProvider;

final class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class);
        $this->app->bind(HostResolver::class, SystemHostResolver::class);
    }
}
