<?php

declare(strict_types=1);

use App\Modules\Ingest\Http\Controllers\AgentAuthController;
use App\Modules\Ingest\Http\Controllers\DeploymentController;
use App\Modules\Ingest\Http\Controllers\EventController;
use App\Modules\Ingest\Http\Controllers\HealthController;
use App\Modules\Ingest\Http\Controllers\HeartbeatController;
use App\Modules\Ingest\Http\Controllers\NightwatchController;
use App\Modules\Ingest\Http\Controllers\QueueController;
use App\Modules\Ingest\Http\Controllers\ScheduleController;
use App\Modules\Ingest\Http\Middleware\AuthenticateMachine;
use App\Modules\Ingest\Http\Middleware\DecodeBody;
use App\Modules\Ingest\Http\Middleware\LimitMachineRequests;
use App\Modules\Ingest\Http\Middleware\RememberContact;
use Illuminate\Support\Facades\Route;

Route::post('api/agent-auth', AgentAuthController::class)
    ->middleware([AuthenticateMachine::class, LimitMachineRequests::class.':sign-in']);

Route::post('api/ingest/nightwatch', NightwatchController::class)
    ->middleware([AuthenticateMachine::class.':session', LimitMachineRequests::class, DecodeBody::class.':'.DecodeBody::BATCH, RememberContact::class]);

Route::middleware([AuthenticateMachine::class, LimitMachineRequests::class, DecodeBody::class, RememberContact::class])->group(function (): void {
    Route::post('api/deployments', DeploymentController::class);
    Route::post('api/v1/ingest/events', EventController::class);
    Route::post('api/v1/ingest/heartbeat', HeartbeatController::class);
    Route::post('api/v1/ingest/health', HealthController::class);
    Route::post('api/v1/ingest/queues', QueueController::class);
    Route::post('api/v1/ingest/schedule', ScheduleController::class);
});
