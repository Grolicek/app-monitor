<?php

declare(strict_types=1);

namespace App\Modules\Problems;

use Illuminate\Support\ServiceProvider;

final class ProblemsServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
    }
}
