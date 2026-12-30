<?php

declare(strict_types=1);

use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Core\Enums\ServiceStatus;
use App\Core\Enums\Severity;
use App\Models\Export;
use App\Models\Problem;
use App\Models\Service;
use App\Modules\Export\Zabbix\SummaryBuilder;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Api\Office;

beforeEach(function () {
    $this->office = Office::open();
    $this->office->environment->update(['last_event_at' => now()]);
    $this->actingAs($this->office->user);
    $this->overview = function (): array {
        Cache::flush();

        return $this->getJson($this->office->url('overview'))->assertOk()->json('data');
    };
});

it('leaves muted problems out of every count and out of the status', function () {
    $service = Service::factory()->for($this->office->environment)->create(['status' => ServiceStatus::Silent]);
    $muted = Problem::factory()->for($this->office->environment)->create([
        'state' => ProblemState::Muted, 'severity' => Severity::Critical, 'kind' => ProblemKind::Silence, 'service_id' => $service->id,
        'owner_id' => $this->office->user->id,
    ]);

    $overview = ($this->overview)();
    $list = $this->getJson($this->office->url('problems'))->assertOk();

    expect($overview['status'])->toBe('ok')
        ->and($overview['counts'])->toMatchArray(['critical' => 0, 'warning' => 0])
        ->and($overview['problems'])->toBe([])
        ->and($overview['environments'][0])->toMatchArray(['status' => 'ok', 'openProblems' => ['critical' => 0, 'warning' => 0]])
        ->and($overview['environments'][0]['services'][0]['status'])->toBe('silent')
        ->and($list->json('data'))->toBe([])
        ->and($list->json('meta.counts'))->toBe(['unresolved' => 0, 'critical' => 0, 'warning' => 0, 'mine' => 0]);
    $this->getJson($this->office->url('problems?state=muted'))->assertJsonPath('data.*.id', [$muted->id]);
    $this->getJson($this->office->url('problems?state=all'))->assertJsonPath('data.*.id', [$muted->id]);
});

it('counts the problem again once its mute ends', function () {
    $problem = Problem::factory()->for($this->office->environment)->create();
    $this->postJson($this->office->url("problems/{$problem->id}/mute"), ['minutes' => null])->assertOk();
    $this->getJson($this->office->url('overview'))->assertJsonPath('data.counts.warning', 0);

    $this->postJson($this->office->url("problems/{$problem->id}/unmute"))->assertOk();
    $this->getJson($this->office->url('overview'))->assertJsonPath('data.counts.warning', 1);
});

it('keeps a service in the status while one of its problems is not muted', function () {
    $service = Service::factory()->for($this->office->environment)->create(['status' => ServiceStatus::Silent]);
    $attributes = ['service_id' => $service->id, 'severity' => Severity::Critical];
    $outage = Problem::factory()->for($this->office->environment)->create([...$attributes, 'kind' => ProblemKind::Silence, 'state' => ProblemState::Muted]);
    $report = Problem::factory()->for($this->office->environment)->create([...$attributes, 'kind' => ProblemKind::Health]);

    expect(($this->overview)()['status'])->toBe('critical');

    $report->update(['parent_id' => $outage->id]);
    expect(($this->overview)()['status'])->toBe('ok');
});

it('tells the export the same status', function () {
    $service = Service::factory()->for($this->office->environment)->create(['status' => ServiceStatus::Critical]);
    Problem::factory()->for($this->office->environment)->create([
        'state' => ProblemState::Muted, 'severity' => Severity::Critical, 'kind' => ProblemKind::Health, 'service_id' => $service->id,
    ]);
    $export = new Export(['workspace_id' => $this->office->workspace->id, 'type' => 'zabbix', 'config' => []]);

    expect(app(SummaryBuilder::class)->build($export)['environments'][0])->toMatchArray(['status' => 0, 'openCriticals' => 0]);
});
