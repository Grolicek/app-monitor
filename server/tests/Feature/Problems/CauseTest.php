<?php

declare(strict_types=1);

namespace Tests\Feature\Problems;

use App\Core\Enums\EventType;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Core\Enums\Severity;
use App\Models\Environment;
use App\Models\Problem;
use App\Models\User;
use App\Modules\Problems\ProblemActions;

require_once __DIR__.'/helpers.php';

const JOB = 'App\Jobs\Import';

beforeEach(function (): void {
    startOn();
    $this->environment = environment();
    channelFor($this->environment);
});

function brokenPages(Environment $environment, int $count, bool $withRequests = true, bool $withExceptions = true, string $trace = 'page', string $exception = 'DomainException'): void
{
    foreach (range(1, $count) as $number) {
        if ($withExceptions) {
            events($environment, EventType::Exception, group: $exception, status: 'unhandled', traceId: "{$trace}-{$number}", payload: [
                'exceptionClass' => $exception, 'message' => 'No customer', 'origin' => 'request', 'originName' => "GET /orders/{$number}",
            ]);
        }

        if ($withRequests) {
            events($environment, EventType::Request, group: 'GET /orders/{order}', statusCode: 500, traceId: "{$trace}-{$number}", payload: ['exceptions' => 1]);
        }
    }
}

function failedJobs(Environment $environment, int $count, bool $withAttempts = true, bool $withExceptions = true, string $trace = 'jobs'): void
{
    if ($withExceptions) {
        events($environment, EventType::Exception, $count, group: 'RuntimeException', status: 'unhandled', traceId: $trace, payload: [
            'exceptionClass' => 'RuntimeException', 'message' => 'Refused', 'origin' => 'job', 'originName' => JOB,
        ]);
    }

    if ($withAttempts) {
        events($environment, EventType::JobAttempt, $count, 'failed', JOB, traceId: $trace);
    }
}

function problemOf(Environment $environment, ProblemKind $kind): Problem
{
    return Problem::query()->where('environment_id', $environment->id)->where('kind', $kind)->sole();
}

function evaluateFor(Environment $environment, int $minutes): void
{
    foreach (range(1, $minutes) as $minute) {
        minutesPass(1);
        evaluate($environment);
    }
}

/**
 * @return list<string>
 */
function told(): array
{
    return array_map(fn ($message): string => $message->reason->value.' '.$message->kind?->value, RecordingChannel::$messages);
}

it('sends one message for 300 broken pages', function (): void {
    brokenPages($this->environment, 300);
    evaluateFor($this->environment, 5);

    $exception = problemOf($this->environment, ProblemKind::Exception);
    $errors = problemOf($this->environment, ProblemKind::ServerErrors);
    expect(told())->toBe(['opened exception'])
        ->and($errors->parent_id)->toBe($exception->id)
        ->and($errors->severity)->toBe(Severity::Critical);

    evaluateFor($this->environment, 10);
    expect($errors->refresh()->state)->toBe(ProblemState::Resolved)->and(told())->toBe(['opened exception']);
});

it('raises an exception that causes critical server errors', function (): void {
    brokenPages($this->environment, 30);
    evaluateFor($this->environment, 3);

    expect(told())->toBe(['worsened exception'])->and(problemOf($this->environment, ProblemKind::Exception)->severity)->toBe(Severity::Critical)
        ->and(RecordingChannel::$messages[0]->severity)->toBe(Severity::Critical);
});

it('waits for the exceptions that the requests announce', function (): void {
    brokenPages($this->environment, 100, withExceptions: false);
    evaluateFor($this->environment, 1);
    expect(told())->toBe([]);

    brokenPages($this->environment, 100, withRequests: false);
    evaluateFor($this->environment, 5);
    expect(told())->toBe(['opened exception']);
});

it('stays with its first word when the exceptions arrive very late', function (): void {
    brokenPages($this->environment, 100, withExceptions: false);
    evaluateFor($this->environment, 5);
    expect(told())->toBe(['opened server_errors']);

    brokenPages($this->environment, 100, withRequests: false);
    evaluateFor($this->environment, 3);
    expect(told())->toBe(['opened server_errors'])
        ->and(problemOf($this->environment, ProblemKind::ServerErrors)->parent_id)->toBe(problemOf($this->environment, ProblemKind::Exception)->id);
});

it('still alerts for server errors without a known exception', function (?string $traceId): void {
    events($this->environment, EventType::Request, 300, group: 'GET /', statusCode: 502, traceId: $traceId);
    evaluateFor($this->environment, 1);

    expect(told())->toBe(['opened server_errors']);
})->with([null, 'trace']);

it('does not blame the exception of a job for the request that queued it', function (): void {
    events($this->environment, EventType::Request, 300, group: 'GET /', statusCode: 502, traceId: 'jobs');
    failedJobs($this->environment, 1);
    evaluateFor($this->environment, 1);

    expect(told())->toBe(['opened server_errors'])->and(problemOf($this->environment, ProblemKind::ServerErrors)->parent_id)->toBeNull();
});

it('lets server errors fade when a person resolved their exception', function (): void {
    brokenPages($this->environment, 100);
    evaluateFor($this->environment, 2);
    app(ProblemActions::class)->resolve(problemOf($this->environment, ProblemKind::Exception), User::factory()->create());
    evaluateFor($this->environment, 12);

    expect(told())->toBe(['opened exception', 'resolved exception'])
        ->and(problemOf($this->environment, ProblemKind::ServerErrors)->state)->toBe(ProblemState::Resolved);

    brokenPages($this->environment, 100, trace: 'again');
    evaluateFor($this->environment, 3);
    expect(told())->toBe(['opened exception', 'resolved exception', 'reopened exception']);
});

it('sends one message for 300 failed jobs', function (bool $shareOneTrace): void {
    foreach (range(1, 3) as $batch) {
        failedJobs($this->environment, 100, trace: $shareOneTrace ? 'jobs' : "jobs-{$batch}");
        evaluateFor($this->environment, 1);
    }

    evaluateFor($this->environment, 3);
    $job = problemOf($this->environment, ProblemKind::FailedJob);
    $exception = problemOf($this->environment, ProblemKind::Exception);

    expect(told())->toBe(['opened failed_job'])
        ->and($job->occurrences)->toBe(300)
        ->and($exception->parent_id)->toBe($job->id)
        ->and($exception->occurrences)->toBe(300)
        ->and(RecordingChannel::$messages[0]->facts)->toContain(['label' => 'Error', 'value' => 'Refused']);
})->with([true, false]);

it('sends one message when either half of failed jobs arrives first', function (bool $areExceptionsFirst): void {
    failedJobs($this->environment, 300, withAttempts: ! $areExceptionsFirst, withExceptions: $areExceptionsFirst);
    evaluateFor($this->environment, 1);
    failedJobs($this->environment, 300, withAttempts: $areExceptionsFirst, withExceptions: ! $areExceptionsFirst);
    evaluateFor($this->environment, 4);

    expect(told())->toBe(['opened failed_job']);
})->with([true, false]);

it('does not repeat an exception when its job fails for good much later', function (): void {
    failedJobs($this->environment, 100, withAttempts: false);
    evaluateFor($this->environment, 5);
    expect(told())->toBe(['opened exception']);

    failedJobs($this->environment, 100, withExceptions: false);
    evaluateFor($this->environment, 3);
    expect(told())->toBe(['opened exception'])
        ->and(problemOf($this->environment, ProblemKind::Exception)->parent_id)->toBe(problemOf($this->environment, ProblemKind::FailedJob)->id);
});

it('ends the exception together with its failed job', function (): void {
    failedJobs($this->environment, 300);
    evaluateFor($this->environment, 1);
    app(ProblemActions::class)->resolve(problemOf($this->environment, ProblemKind::FailedJob), User::factory()->create());
    evaluateFor($this->environment, 5);

    expect(told())->toBe(['opened failed_job', 'resolved failed_job'])
        ->and(problemOf($this->environment, ProblemKind::Exception)->state)->toBe(ProblemState::Resolved);

    failedJobs($this->environment, 300);
    evaluateFor($this->environment, 3);
    expect(told())->toBe(['opened failed_job', 'resolved failed_job', 'reopened failed_job'])
        ->and(problemOf($this->environment, ProblemKind::Exception)->state)->toBe(ProblemState::Open);
});

it('keeps an exception on its own that mostly happens outside the job', function (): void {
    failedJobs($this->environment, 5);
    evaluateFor($this->environment, 1);
    expect(problemOf($this->environment, ProblemKind::Exception)->parent_id)->not->toBeNull();

    events($this->environment, EventType::Exception, 100, group: 'RuntimeException', traceId: 'page', payload: ['origin' => 'request', 'originName' => 'GET /']);
    evaluateFor($this->environment, 1);

    expect(problemOf($this->environment, ProblemKind::Exception)->parent_id)->toBeNull()->and(told())->toBe(['worsened exception']);
});
