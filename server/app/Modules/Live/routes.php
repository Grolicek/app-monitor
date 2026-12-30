<?php

declare(strict_types=1);

use App\Modules\Live\Http\LiveTicketController;
use Illuminate\Support\Facades\Route;

Route::post('api/v1/live', LiveTicketController::class)->middleware(['web', 'auth', 'throttle:live']);
