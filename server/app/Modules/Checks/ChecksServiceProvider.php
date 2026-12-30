<?php

declare(strict_types=1);

namespace App\Modules\Checks;

use Illuminate\Support\ServiceProvider;

final class ChecksServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
    }
}
