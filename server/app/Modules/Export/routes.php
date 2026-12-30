<?php

declare(strict_types=1);

use App\Modules\Export\Http\ReadSummaryController;
use Illuminate\Support\Facades\Route;

Route::get('/export/zabbix', ReadSummaryController::class)
    ->middleware('throttle:120,1')
    ->name('export.zabbix');
