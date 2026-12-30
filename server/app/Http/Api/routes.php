<?php

declare(strict_types=1);

use App\Http\Api\Controllers\ChannelController;
use App\Http\Api\Controllers\CheckController;
use App\Http\Api\Controllers\DirectoryPeopleController;
use App\Http\Api\Controllers\EnvironmentController;
use App\Http\Api\Controllers\ExportController;
use App\Http\Api\Controllers\HealthController;
use App\Http\Api\Controllers\IssueConnectionController;
use App\Http\Api\Controllers\MemberAccountController;
use App\Http\Api\Controllers\MemberController;
use App\Http\Api\Controllers\MetricController;
use App\Http\Api\Controllers\MyNotificationsController;
use App\Http\Api\Controllers\OverviewController;
use App\Http\Api\Controllers\ProblemActionController;
use App\Http\Api\Controllers\ProblemController;
use App\Http\Api\Controllers\ProjectController;
use App\Http\Api\Controllers\ServiceController;
use App\Http\Api\Controllers\SettingsController;
use App\Http\Api\Controllers\WorkController;
use App\Modules\System\Http\AuditController;
use Illuminate\Support\Facades\Route;

Route::get('overview', OverviewController::class);
Route::get('problems', [ProblemController::class, 'index']);
Route::get('problems/{problem}', [ProblemController::class, 'show']);
Route::get('problems/{problem}/events', [ProblemController::class, 'events']);
Route::get('projects', [ProjectController::class, 'index']);
Route::get('projects/{project}', [ProjectController::class, 'show']);
Route::get('environments/{environment}', [EnvironmentController::class, 'show']);
Route::get('environments/{environment}/metrics', [MetricController::class, 'series']);
Route::get('environments/{environment}/groups', [MetricController::class, 'groups']);
Route::get('environments/{environment}/events', [MetricController::class, 'events']);
Route::get('environments/{environment}/queues', [WorkController::class, 'queues']);
Route::get('environments/{environment}/tasks', [WorkController::class, 'tasks']);
Route::get('environments/{environment}/checks', [CheckController::class, 'index']);
Route::get('events/{event}', [MetricController::class, 'event']);
Route::get('members', [MemberController::class, 'index']);
Route::get('notifications/mine', [MyNotificationsController::class, 'show']);
Route::patch('notifications/mine', [MyNotificationsController::class, 'update']);
Route::get('settings', [SettingsController::class, 'show']);
Route::get('modules', [SettingsController::class, 'modules']);

Route::middleware('role:member')->prefix('problems/{problem}')->group(function (): void {
    Route::post('acknowledge', [ProblemActionController::class, 'acknowledge']);
    Route::post('mute', [ProblemActionController::class, 'mute']);
    Route::post('unmute', [ProblemActionController::class, 'unmute']);
    Route::post('resolve', [ProblemActionController::class, 'resolve']);
    Route::post('reopen', [ProblemActionController::class, 'reopen']);
    Route::post('assign', [ProblemActionController::class, 'assign']);
    Route::post('comment', [ProblemActionController::class, 'comment']);
    Route::post('issue', [ProblemActionController::class, 'createIssue']);
    Route::post('fix', [ProblemActionController::class, 'proposeFix']);
});

Route::middleware('role:owner')->group(function (): void {
    Route::get('health', HealthController::class);

    Route::post('projects', [ProjectController::class, 'store']);
    Route::patch('projects/{project}', [ProjectController::class, 'update']);
    Route::delete('projects/{project}', [ProjectController::class, 'destroy']);
    Route::post('projects/{project}/environments', [EnvironmentController::class, 'store']);
    Route::get('projects/{project}/issue-connection', [IssueConnectionController::class, 'show']);
    Route::put('projects/{project}/issue-connection', [IssueConnectionController::class, 'update']);
    Route::delete('projects/{project}/issue-connection', [IssueConnectionController::class, 'destroy']);

    Route::patch('environments/{environment}', [EnvironmentController::class, 'update']);
    Route::delete('environments/{environment}', [EnvironmentController::class, 'destroy']);
    Route::post('environments/{environment}/token', [EnvironmentController::class, 'token']);
    Route::post('environments/{environment}/quiet', [EnvironmentController::class, 'quiet']);
    Route::post('environments/{environment}/checks', [CheckController::class, 'store']);

    Route::patch('services/{service}', [ServiceController::class, 'update']);
    Route::delete('services/{service}', [ServiceController::class, 'destroy']);
    Route::patch('checks/{check}', [CheckController::class, 'update']);
    Route::delete('checks/{check}', [CheckController::class, 'destroy']);

    Route::get('channels', [ChannelController::class, 'index']);
    Route::post('channels', [ChannelController::class, 'store']);
    Route::patch('channels/{channel}', [ChannelController::class, 'update']);
    Route::delete('channels/{channel}', [ChannelController::class, 'destroy']);
    Route::post('channels/{channel}/test', [ChannelController::class, 'test'])->middleware('throttle:10,1');

    Route::get('exports', [ExportController::class, 'index']);
    Route::post('exports', [ExportController::class, 'store']);
    Route::patch('exports/{export}', [ExportController::class, 'update']);
    Route::delete('exports/{export}', [ExportController::class, 'destroy']);
    Route::post('exports/{export}/token', [ExportController::class, 'token']);

    Route::post('members', [MemberController::class, 'store'])->middleware('throttle:invitations');
    Route::get('directory/people', DirectoryPeopleController::class)->middleware('throttle:directory');
    Route::get('members/{membership}', [MemberAccountController::class, 'show']);
    Route::patch('members/{membership}/account', [MemberAccountController::class, 'update'])->middleware('throttle:directory');
    Route::post('members/{membership}/account/password-link', [MemberAccountController::class, 'sendPasswordLink'])->middleware('throttle:invitations');
    Route::delete('members/{membership}/account/two-factor', [MemberAccountController::class, 'removeTwoFactor']);
    Route::delete('members/{membership}/account/sessions', [MemberAccountController::class, 'endSessions']);
    Route::delete('members/{membership}/account/sessions/{session}', [MemberAccountController::class, 'endSession']);
    Route::patch('members/{membership}', [MemberController::class, 'update']);
    Route::delete('members/{membership}', [MemberController::class, 'destroy']);

    Route::patch('settings', [SettingsController::class, 'update']);
    Route::get('audit', [AuditController::class, 'workspace']);
});
