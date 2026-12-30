<?php

declare(strict_types=1);

use App\Models\UpdateRun;
use App\Modules\Updates\StandardInput;
use Illuminate\Support\Facades\Artisan;

require_once __DIR__.'/../System/helpers.php';

const UPDATES = '/api/v1/system/updates';

/** @return array{action: string, runId: int|null, version: string|null, keepsBackups: int} */
function poll(): array
{
    expect(Artisan::call('monitor:update:poll', ['--engine' => 'quadlet', '--updater-version' => '1.0.0']))->toBe(0);

    return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
}

/** @param  array<string, mixed>  $arguments */
function tell(string $command, mixed $input, array $arguments = []): int
{
    $text = is_string($input) ? $input : json_encode($input, JSON_THROW_ON_ERROR);
    app()->bind(StandardInput::class, fn (): StandardInput => new StandardInput('data:text/plain;base64,'.base64_encode($text)));

    return Artisan::call("monitor:update:{$command}", $arguments);
}

function offer(string $version, array $more = []): int
{
    return tell('available', ['version' => $version, 'digest' => 'sha256:'.str_repeat('a', 64), 'notes' => '- New', 'publishedAt' => '2027-01-01T10:00:00Z', ...$more]);
}

function sendReport(int $run, string $status, ?string $step = null, array $more = []): int
{
    return tell('report', ['status' => $status, 'step' => $step, ...$more], ['run' => $run]);
}

function runAutomatically(array $changes = []): void
{
    config(['monitor.updates' => ['is_automatic' => true, 'starts_at' => '03:00', 'window_hours' => 2, 'days' => [], 'keeps_backups' => 5, ...$changes]]);
}

function latestRun(): UpdateRun
{
    return UpdateRun::query()->latest('id')->firstOrFail();
}
