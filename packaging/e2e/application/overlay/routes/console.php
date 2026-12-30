<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('report:send', function (): void {
    $this->info('The report was sent.');
});

Schedule::command('report:send')->everyMinute();
