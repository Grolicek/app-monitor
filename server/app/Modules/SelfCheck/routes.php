<?php

declare(strict_types=1);

use App\Modules\SelfCheck\Http\HealthController;
use App\Modules\SelfCheck\Http\ReadyController;
use Illuminate\Support\Facades\Route;

Route::get('readyz', ReadyController::class);
Route::get('healthz', HealthController::class);
