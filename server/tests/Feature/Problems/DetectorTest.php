<?php

declare(strict_types=1);

namespace Tests\Feature\Problems;

use App\Core\Enums\EventType;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Core\Enums\ServiceStatus;
use App\Core\Enums\Severity;
use App\Models\Check;
use App\Models\Environment;
use App\Models\Problem;
use App\Models\Queue;
use App\Models\ScheduledTask;
use App\Models\Service;
use Carbon\CarbonImmutable;

require_once __DIR__.'/helpers.php';

beforeEach(function (): void {
    startOn();
    $this->environment = environment();
});

function severityOf(Environment $environment, ProblemKind $kind): ?Severity
{
    return Problem::query()
        ->where('environment_id', $environment->id)
        ->where('kind', $kind)
        ->whereNot('state', ProblemState::Resolved)
        ->first()
        ?->severity;
}

function check(Environment $environment, array $attributes): Check
{
    return Check::query()->create([
        'environment_id' => $environment->id,
        'type' => 'http',
        'name' => 'Home page',
        'last_status' => ServiceStatus::Critical,
        'last_summary' => 'Answered with status 500, expected 200.',
        'last_run_at' => now(),
        ...$attributes,
    ]);
}

it('notices a silent service past its interval and the limit', function (): void {
    $service = Service::factory()->for($this->environment)->create([
        'expected_every_seconds' => 60,
        'last_seen_at' => now()->subSeconds(240),
    ]);
    evaluate($this->environment);
    expect(severityOf($this->environment, ProblemKind::Silence))->toBeNull();

    $service->update(['last_seen_at' => now()->subSeconds(241)]);
    evaluate($this->environment);
    expect(severityOf($this->environment, ProblemKind::Silence))->toBe(Severity::Critical)
        ->and($service->refresh()->status)->toBe(ServiceStatus::Silent);

    $service->update(['last_seen_at' => now(), 'status' => ServiceStatus::Ok]);
    evaluate($this->environment);
    expect(severityOf($this->environment, ProblemKind::Silence))->toBeNull();
});

it('expects nothing from a service that never reported or has no interval', function (): void {
    Service::factory()->for($this->environment)->create(['expected_every_seconds' => 60, 'last_seen_at' => null]);
    Service::factory()->for($this->environment)->create(['last_seen_at' => now()->subDay()]);
    evaluate($this->environment);

    expect(Problem::query()->count())->toBe(0);
});

it('blames no service for a pause of the monitor itself', function (): void {
    Service::factory()->for($this->environment)->create(['expected_every_seconds' => 60, 'last_seen_at' => now()]);
    evaluate($this->environment);
    minutesPass(60);
    evaluate($this->environment);
    minutesPass(4);
    evaluate($this->environment);
    expect(Problem::query()->count())->toBe(0);

    minutesPass(1);
    evaluate($this->environment);
    expect(severityOf($this->environment, ProblemKind::Silence))->toBe(Severity::Critical);
});

it('judges a health report by its duration', function (ServiceStatus $status, int $minutes, Severity $severity): void {
    $service = Service::factory()->for($this->environment)->create([
        'name' => 'Worker',
        'status' => $status,
        'status_since' => now(),
        'health' => [
            ['name' => 'memory', 'status' => 'ok', 'value' => null, 'output' => null],
            ['name' => 'database', 'status' => $status->value, 'value' => '9 ms', 'output' => 'Slow'],
        ],
    ]);
    minutesPass($minutes);
    CarbonImmutable::setTestNow(now()->subSecond());
    evaluate($this->environment);
    expect(severityOf($this->environment, ProblemKind::Health))->toBeNull();

    CarbonImmutable::setTestNow(now()->addSecond());
    evaluate($this->environment);
    $problem = Problem::query()->sole();
    expect($problem->severity)->toBe($severity)
        ->and($problem->title)->toContain('Worker')->toContain('database')->not->toContain('memory')
        ->and($problem->context['message'])->toBe('Slow');

    $service->update(['status' => ServiceStatus::Silent, 'status_since' => now()]);
    evaluate($this->environment);
    expect($problem->refresh()->state)->toBe(ProblemState::Open);

    $service->update(['status' => ServiceStatus::Ok, 'status_since' => now()]);
    evaluate($this->environment);
    expect($problem->refresh()->state)->toBe(ProblemState::Resolved);
})->with([
    'warning' => [ServiceStatus::Warning, 5, Severity::Warning],
    'critical' => [ServiceStatus::Critical, 2, Severity::Critical],
]);

it('measures how long the oldest due job waits', function (int $seconds, ?Severity $severity): void {
    Queue::query()->create([
        'environment_id' => $this->environment->id, 'connection' => 'database', 'name' => 'default',
        'waiting' => 5, 'oldest_due_seconds' => $seconds, 'measured_at' => now(),
    ]);
    evaluate($this->environment);

    expect(severityOf($this->environment, ProblemKind::StuckQueue))->toBe($severity);
})->with([[300, null], [301, Severity::Warning], [900, Severity::Warning], [901, Severity::Critical]]);

it('keeps the problem of a queue that is no longer measured', function (): void {
    $queue = Queue::query()->create([
        'environment_id' => $this->environment->id, 'connection' => 'database', 'name' => 'default',
        'oldest_due_seconds' => 1000, 'measured_at' => now(),
    ]);
    evaluate($this->environment);
    minutesPass(11);
    evaluate($this->environment);
    expect(severityOf($this->environment, ProblemKind::StuckQueue))->toBe(Severity::Critical);

    $queue->update(['oldest_due_seconds' => 0, 'measured_at' => now()]);
    evaluate($this->environment);
    expect(severityOf($this->environment, ProblemKind::StuckQueue))->toBeNull();
});

it('counts each failed job once and finds its exception', function (): void {
    events($this->environment, EventType::JobAttempt, 5, 'processed', 'App\Jobs\Import');
    events($this->environment, EventType::JobAttempt, 5, 'released', 'App\Jobs\Import');
    evaluate($this->environment);
    expect(Problem::query()->count())->toBe(0);

    events($this->environment, EventType::Exception, group: 'Boom', traceId: 'trace', payload: [
        'exceptionClass' => 'RuntimeException', 'message' => 'Boom', 'file' => 'app/Jobs/Import.php', 'line' => 12,
        'trace' => [['file' => 'app/Jobs/Import.php:12', 'source' => '', 'code' => null, 'isApplication' => true]],
        'originName' => 'App\Jobs\Import',
    ]);
    events($this->environment, EventType::JobAttempt, 1, 'failed', 'App\Jobs\Import', traceId: 'trace');
    evaluate($this->environment);
    evaluate($this->environment);

    $problem = Problem::query()->where('kind', ProblemKind::FailedJob)->sole();
    expect($problem->occurrences)->toBe(1)
        ->and($problem->severity)->toBe(Severity::Warning)
        ->and($problem->context['exceptionClass'])->toBe('RuntimeException')
        ->and($problem->context['trace'])->toHaveCount(1);

    events($this->environment, EventType::JobAttempt, 8, 'failed', 'App\Jobs\Import');
    evaluate($this->environment);
    expect($problem->refresh()->severity)->toBe(Severity::Warning);

    events($this->environment, EventType::JobAttempt, 1, 'failed', 'App\Jobs\Import');
    evaluate($this->environment);
    expect($problem->refresh()->severity)->toBe(Severity::Critical)->and($problem->occurrences)->toBe(10);
});

it('forgets job failures older than an hour', function (): void {
    events($this->environment, EventType::JobAttempt, 9, 'failed', 'App\Jobs\Import');
    evaluate($this->environment);
    minutesPass(61);
    events($this->environment, EventType::JobAttempt, 1, 'failed', 'App\Jobs\Import');
    evaluate($this->environment);

    expect(severityOf($this->environment, ProblemKind::FailedJob))->toBe(Severity::Warning);
});

it('counts each exception once and worsens at 50 in 10 minutes', function (): void {
    $payload = ['exceptionClass' => 'RuntimeException', 'message' => 'Boom'];
    events($this->environment, EventType::Exception, 49, group: 'Boom', payload: $payload);
    evaluate($this->environment);
    evaluate($this->environment);
    $problem = Problem::query()->sole();
    expect($problem->occurrences)->toBe(49)->and($problem->severity)->toBe(Severity::Warning);

    events($this->environment, EventType::Exception, 1, group: 'Boom', payload: $payload);
    evaluate($this->environment);
    expect($problem->refresh()->severity)->toBe(Severity::Critical)->and($problem->occurrences)->toBe(50);
});

it('resolves an exception after 14 days without a repeat', function (): void {
    events($this->environment, EventType::Exception, group: 'Boom');
    evaluate($this->environment);
    minutesPass(14 * 24 * 60 - 1);
    evaluate($this->environment);
    expect(severityOf($this->environment, ProblemKind::Exception))->toBe(Severity::Warning);

    minutesPass(1);
    evaluate($this->environment);
    expect(severityOf($this->environment, ProblemKind::Exception))->toBeNull();
});

it('judges failed and missed runs of a task together', function (int $failures, int $lateMinutes, ?Severity $severity): void {
    ScheduledTask::query()->create([
        'environment_id' => $this->environment->id, 'group_hash' => 'task', 'name' => 'reports:send',
        'cron' => '*/10 * * * *', 'consecutive_failures' => $failures, 'last_status' => $failures > 0 ? 'failed' : 'processed',
        'listed_at' => now(), 'next_due_at' => now()->subMinutes($lateMinutes),
    ]);
    evaluate($this->environment);

    expect(severityOf($this->environment, ProblemKind::ScheduledTask))->toBe($severity);
})->with([
    'on time' => [0, 5, null],
    'late' => [0, 6, Severity::Warning],
    'failed once' => [1, 0, Severity::Warning],
    'failed twice' => [2, 0, Severity::Warning],
    'failed three times' => [3, 0, Severity::Critical],
    'missed twice' => [0, 20, Severity::Warning],
    'missed three times' => [0, 26, Severity::Critical],
    'failed twice and missed once' => [2, 6, Severity::Critical],
]);

it('allows a long task its usual duration', function (): void {
    ScheduledTask::query()->create([
        'environment_id' => $this->environment->id, 'group_hash' => 'task', 'name' => 'import', 'cron' => '0 * * * *',
        'last_duration_us' => 20 * 60 * 1_000_000, 'listed_at' => now(), 'next_due_at' => now()->subMinutes(20),
    ]);
    evaluate($this->environment);

    expect(Problem::query()->count())->toBe(0);
});

it('hides missed tasks while the whole application is silent', function (): void {
    $this->environment->update(['last_event_at' => now()->subHour()]);
    Service::factory()->for($this->environment)->create(['expected_every_seconds' => 60, 'last_seen_at' => now()->subHour()]);
    ScheduledTask::query()->create([
        'environment_id' => $this->environment->id, 'group_hash' => 'task', 'name' => 'import', 'cron' => '* * * * *',
        'listed_at' => now()->subHour(), 'next_due_at' => now()->subHour(),
    ]);
    evaluate($this->environment);

    expect(Problem::query()->pluck('kind')->all())->toBe([ProblemKind::Silence]);
});

it('compares server errors with all requests', function (int $errors, int $requests, ?Severity $severity): void {
    events($this->environment, EventType::Request, $errors, group: 'GET /orders', statusCode: 500);
    events($this->environment, EventType::Request, $requests - $errors, group: 'GET /', statusCode: 200);
    evaluate($this->environment);

    expect(severityOf($this->environment, ProblemKind::ServerErrors))->toBe($severity);
})->with([
    'nine errors' => [9, 20, null],
    'ten errors of a thousand' => [10, 1000, Severity::Warning],
    'below one percent' => [10, 1001, null],
    'nineteen errors' => [19, 100, Severity::Warning],
    'twenty errors of four hundred' => [20, 400, Severity::Critical],
    'below five percent' => [20, 401, Severity::Warning],
]);

it('forgets server errors when they stop', function (): void {
    events($this->environment, EventType::Request, 20, group: 'GET /orders', statusCode: 500);
    evaluate($this->environment);
    $problem = Problem::query()->sole();
    expect($problem->context['facts'][3]['value'])->toBe('GET /orders (20)');

    minutesPass(11);
    evaluate($this->environment);
    expect($problem->refresh()->state)->toBe(ProblemState::Resolved);
});

it('reports a route that stays slow', function (int $milliseconds, int $slowMinutes, bool $isReported): void {
    foreach (range(14, 0) as $minutesAgo) {
        events(
            $this->environment,
            EventType::Request,
            10,
            group: 'GET /reports',
            statusCode: 200,
            milliseconds: $minutesAgo < $slowMinutes ? $milliseconds : 50,
            occurredAt: now()->subMinutes($minutesAgo),
        );
    }

    evaluate($this->environment);

    expect(severityOf($this->environment, ProblemKind::SlowRoute))->toBe($isReported ? Severity::Warning : null);
})->with([
    'below the limit' => [1800, 15, false],
    'above the limit' => [2300, 15, true],
    'short peak' => [9000, 4, false],
]);

it('warns about a certificate and confirms a critical result', function (): void {
    $check = check($this->environment, ['type' => 'certificate', 'last_status' => ServiceStatus::Ok, 'consecutive_failures' => 0]);
    evaluate($this->environment);
    expect(severityOf($this->environment, ProblemKind::Certificate))->toBeNull();

    $check->update(['last_status' => ServiceStatus::Warning, 'consecutive_failures' => 1]);
    evaluate($this->environment);
    expect(severityOf($this->environment, ProblemKind::Certificate))->toBe(Severity::Warning);

    $check->update(['last_status' => ServiceStatus::Critical, 'consecutive_failures' => 2]);
    evaluate($this->environment);
    expect(severityOf($this->environment, ProblemKind::Certificate))->toBe(Severity::Critical);

    $check->update(['last_status' => ServiceStatus::Ok, 'consecutive_failures' => 0]);
    evaluate($this->environment);
    expect(severityOf($this->environment, ProblemKind::Certificate))->toBeNull();
});

it('waits for enough failures of a check', function (array $check, ?Severity $severity): void {
    check($this->environment, $check);
    evaluate($this->environment);

    expect(severityOf($this->environment, ProblemKind::Check))->toBe($severity);
})->with([
    'two missed minutes' => [['consecutive_failures' => 2], null],
    'three missed minutes' => [['consecutive_failures' => 3], Severity::Critical],
    'health report once' => [['type' => 'health', 'consecutive_failures' => 1], null],
    'health report twice' => [['type' => 'health', 'consecutive_failures' => 2], Severity::Critical],
    'short warning' => [['type' => 'health', 'consecutive_failures' => 4, 'last_status' => ServiceStatus::Warning], null],
    'long warning' => [['type' => 'health', 'consecutive_failures' => 5, 'last_status' => ServiceStatus::Warning], Severity::Warning],
    'rare check once' => [['interval_seconds' => 600, 'consecutive_failures' => 1], null],
    'disabled' => [['is_enabled' => false, 'consecutive_failures' => 9], null],
]);

it('names the check and ends its problem only with a passing result', function (): void {
    $check = check($this->environment, ['consecutive_failures' => 3]);
    evaluate($this->environment);
    $problem = Problem::query()->sole();
    expect($problem->title)->toContain('Home page')->and($problem->context['message'])->toContain('500');

    $check->update(['last_status' => ServiceStatus::Unknown, 'consecutive_failures' => 4]);
    evaluate($this->environment);
    expect($problem->refresh()->state)->toBe(ProblemState::Open);

    $check->update(['last_status' => ServiceStatus::Ok, 'consecutive_failures' => 0]);
    evaluate($this->environment);
    expect($problem->refresh()->state)->toBe(ProblemState::Resolved);
});

it('uses the limits of the environment', function (): void {
    $this->environment->update(['limits' => ['queue_warning_seconds' => 10, 'queue_critical_seconds' => 20]]);
    Queue::query()->create([
        'environment_id' => $this->environment->id, 'connection' => 'database', 'name' => 'default',
        'oldest_due_seconds' => 21, 'measured_at' => now(),
    ]);
    evaluate($this->environment);

    expect(severityOf($this->environment, ProblemKind::StuckQueue))->toBe(Severity::Critical);
});
