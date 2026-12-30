<?php

declare(strict_types=1);

namespace Tests\Feature\Problems;

use App\Core\Contracts\ProblemRecorder;
use App\Core\Data\ProblemReport;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\Severity;
use App\Models\Service;

require_once __DIR__.'/helpers.php';

beforeEach(function (): void {
    startOn();
    $this->environment = environment();
    channelFor($this->environment);
    $this->database = Service::factory()->for($this->environment)->create(['name' => 'Database', 'slug' => 'database']);
    $this->api = Service::factory()->for($this->environment)->create(['name' => 'Api', 'slug' => 'api']);
    $this->site = Service::factory()->for($this->environment)->create(['name' => 'Site', 'slug' => 'site']);
    $this->api->dependencies()->attach($this->database);
    $this->site->dependencies()->attach($this->api);
});

function outage(Service $service, Severity $severity = Severity::Critical): ProblemReport
{
    return report(ProblemKind::Silence, $severity, "service-{$service->id}", 0, $service->id);
}

it('hides dependents beneath the outage in either order', function (bool $isCauseFirst): void {
    $services = [$this->database, $this->api, $this->site];

    foreach ($isCauseFirst ? $services : array_reverse($services) as $service) {
        record($this->environment, outage($service));
    }

    plan($this->environment);

    $root = $this->database->problems()->sole();
    expect($root->parent_id)->toBeNull()
        ->and($this->api->problems()->sole()->parent_id)->toBe($root->id)
        ->and($this->site->problems()->sole()->parent_id)->toBe($root->id)
        ->and(RecordingChannel::$messages)->toHaveCount(1)
        ->and(RecordingChannel::$messages[0]->problemId)->toBe($root->id);
})->with(['cause first' => true, 'cause last' => false]);

it('notifies a child that remains after its parent recovered', function (): void {
    record($this->environment, outage($this->database));
    record($this->environment, outage($this->api));
    plan($this->environment);

    app(ProblemRecorder::class)->clear($this->environment, outage($this->database)->fingerprint);
    plan($this->environment);
    expect(RecordingChannel::reasons())->toBe(['opened', 'resolved']);

    minutesPass(2);
    plan($this->environment);

    expect(RecordingChannel::reasons())->toBe(['opened', 'resolved', 'opened'])
        ->and(RecordingChannel::$messages[2]->problemId)->toBe($this->api->problems()->sole()->id)
        ->and($this->api->problems()->sole()->parent_id)->toBeNull();
});

it('stays silent about a child that recovers right after its parent', function (): void {
    record($this->environment, outage($this->database));
    record($this->environment, outage($this->api));
    plan($this->environment);
    $recorder = app(ProblemRecorder::class);

    $recorder->clear($this->environment, outage($this->database)->fingerprint);
    plan($this->environment);
    minutesPass(1);
    $recorder->clear($this->environment, outage($this->api)->fingerprint);
    plan($this->environment);

    expect(RecordingChannel::reasons())->toBe(['opened', 'resolved']);
});

it('never hides a critical problem beneath a warning', function (): void {
    record($this->environment, outage($this->database, Severity::Warning));
    $child = record($this->environment, outage($this->api, Severity::Warning));
    expect($child->parent_id)->not->toBeNull();

    $child = record($this->environment, outage($this->api));
    expect($child->parent_id)->toBeNull();

    $root = record($this->environment, outage($this->database));
    expect($child->refresh()->parent_id)->toBe($root->id);
});

it('survives services that depend on each other', function (): void {
    $this->database->dependencies()->attach($this->site);

    foreach ([$this->database, $this->api, $this->site, $this->database] as $service) {
        record($this->environment, outage($service));
    }

    expect($this->environment->problems()->whereNull('parent_id')->count())->toBe(1);
});

it('reports one outage of one service once', function (): void {
    record($this->environment, report(ProblemKind::Health, Severity::Critical, 'api', 0, $this->api->id));
    record($this->environment, outage($this->api));
    plan($this->environment);

    expect(RecordingChannel::reasons())->toBe(['opened']);
});
