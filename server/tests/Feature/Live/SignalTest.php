<?php

declare(strict_types=1);

use App\Core\Contracts\ProblemRecorder;
use App\Core\Data\ProblemReport;
use App\Core\Enums\ChangedPart;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\Severity;
use App\Core\Events\EnvironmentChanged;
use App\Models\Environment;
use App\Modules\Live\ChangeCollector;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\Office;
use Tests\Feature\Live\RecordingHub;

beforeEach(function () {
    $this->office = Office::open();
    $this->hub = RecordingHub::install();
    $this->token = 'live-token';
    Environment::withoutEvents(fn () => $this->office->environment->update(['token_hash' => Environment::hashToken($this->token)]));
    $this->ingest = fn (string $path, array $body) => $this->withToken($this->token)->postJson("/api/v1/ingest/{$path}", $body)->assertSuccessful();
    $this->report = fn (string $title = 'Broken') => app(ProblemRecorder::class)->record($this->office->environment, new ProblemReport(
        fingerprint: 'exception:'.$title,
        kind: ProblemKind::Exception,
        severity: Severity::Critical,
        title: $title,
        occurredAt: CarbonImmutable::now(),
    ));
});

afterEach(fn () => $this->hub->remove());

it('tells what changed and where, and nothing about the content', function () {
    ($this->ingest)('events', ['events' => [['type' => 'log', 'name' => 'secret text', 'occurredAt' => now()->toIso8601String()]]]);

    expect($this->hub->signals)->toBe([[
        'topics' => ["workspaces/{$this->office->workspace->id}"],
        'message' => [
            'workspace' => $this->office->workspace->id,
            'environment' => $this->office->environment->id,
            'parts' => ['traffic'],
        ],
    ]]);
});

it('signals every kind of report', function (string $path, array $body, string $part) {
    ($this->ingest)($path, $body);

    expect($this->hub->parts())->toContain($part);
})->with([
    'heartbeat' => ['heartbeat', ['service' => 'Importer'], 'services'],
    'queues' => ['queues', ['queues' => [['connection' => 'redis', 'name' => 'default', 'waiting' => 1]]], 'queues'],
    'schedule' => ['schedule', ['tasks' => [['name' => 'backup', 'cron' => '0 1 * * *']]], 'schedule'],
]);

it('signals a new problem, a comment and a changed setting', function () {
    $problem = ($this->report)();
    expect($this->hub->parts())->toBe(['problems']);

    $this->hub->openWindow();
    $this->actingAs($this->office->user)->postJson($this->office->url("problems/{$problem->id}/comment"), ['text' => 'Mine'])->assertSuccessful();
    expect($this->hub->parts())->toBe(['problems']);

    $this->hub->openWindow();
    $this->patchJson($this->office->url("projects/{$this->office->project->slug}"), ['name' => 'Store'])->assertSuccessful();
    expect($this->hub->signals)->toHaveCount(1)
        ->and($this->hub->signals[0]['message'])->toBe(['workspace' => $this->office->workspace->id, 'environment' => null, 'parts' => ['settings']]);
});

it('stays silent when the work is rolled back', function () {
    try {
        DB::transaction(function (): void {
            ($this->report)();
            throw new RuntimeException('No');
        });
    } catch (RuntimeException) {
    }

    expect($this->hub->signals)->toBe([]);
});

it('lets each part of an environment speak once in a second', function () {
    $other = Office::open('other');
    $this->hub->openWindow();
    $change = fn (Environment $environment, ChangedPart $part) => event(new EnvironmentChanged($environment->id, $part));

    foreach (range(1, 20) as $ignored) {
        $change($this->office->environment, ChangedPart::Traffic);
    }

    $change($this->office->environment, ChangedPart::Queues);
    $change($other->environment, ChangedPart::Traffic);
    expect($this->hub->signals)->toHaveCount(3);

    usleep(1_050_000);
    $change($this->office->environment, ChangedPart::Traffic);
    expect($this->hub->signals)->toHaveCount(4);
});

it('speaks at once after a signal that did not leave', function () {
    $this->hub->accepts = false;
    event(new EnvironmentChanged($this->office->environment->id, ChangedPart::Traffic));
    $this->hub->accepts = true;
    event(new EnvironmentChanged($this->office->environment->id, ChangedPart::Traffic));

    expect($this->hub->signals)->toHaveCount(1);
});

it('groups the changes of a web request into one signal after the answer', function () {
    $this->hub->remove();
    $this->hub = RecordingHub::install(speaksAtOnce: false);
    event(new EnvironmentChanged($this->office->environment->id, ChangedPart::Traffic));
    event(new EnvironmentChanged($this->office->environment->id, ChangedPart::Queues));
    expect($this->hub->signals)->toBe([]);

    $this->app->terminate();
    app(ChangeCollector::class)->flush();

    expect($this->hub->signals)->toHaveCount(1)->and($this->hub->parts())->toBe(['queues', 'traffic']);
});
