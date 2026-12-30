<?php

declare(strict_types=1);

use App\Core\Enums\ServiceStatus;
use App\Core\Enums\Severity;
use App\Core\Metrics\Histogram;
use App\Models\Environment;
use App\Models\Event;
use App\Models\Export;
use App\Models\MetricBucket;
use App\Models\Problem;
use App\Models\Project;
use App\Models\Queue;
use App\Models\Service;
use App\Models\Workspace;
use App\Modules\Export\Zabbix\SummaryBuilder;
use Illuminate\Support\Facades\DB;

/** @param array<string, mixed> $config */
function zabbixExport(Workspace $workspace, array $config = []): Export
{
    return Export::query()->create([
        'workspace_id' => $workspace->id,
        'type' => 'zabbix',
        'name' => 'Zabbix',
        'token_hash' => Environment::hashToken('export-token-'.$workspace->id),
        'token_hint' => 'oken',
        'config' => $config,
    ])->refresh();
}

function summarizedEnvironment(Workspace $workspace): Environment
{
    $environment = Environment::factory()
        ->for(Project::factory()->for($workspace)->state(['name' => 'Shop']))
        ->create(['last_event_at' => now(), 'current_release' => '1.4.0']);
    $service = Service::factory()->for($environment)->create(['name' => 'Worker', 'status' => ServiceStatus::Warning, 'release' => '2.0']);
    Queue::query()->create(['environment_id' => $environment->id, 'connection' => 'redis', 'name' => 'mail', 'waiting' => 12, 'oldest_due_seconds' => 40]);
    Problem::factory()->for($environment)->create(['service_id' => $service->id, 'severity' => Severity::Critical, 'title' => 'Secret error text']);
    Problem::factory()->for($environment)->create(['severity' => Severity::Warning]);

    foreach ([['mail', 'failed', 10], ['mail', 'failed', 50], ['mail', 'processed', 10], ['mail', 'failed', 70], ['other', 'failed', 10]] as [$queue, $status, $minutes]) {
        Event::query()->create([
            'environment_id' => $environment->id,
            'type' => 'job_attempt',
            'group_hash' => 'x',
            'name' => 'SendMail',
            'status' => $status,
            'payload' => ['connection' => 'redis', 'queue' => $queue],
            'occurred_at' => now()->subMinutes($minutes),
        ]);
    }

    foreach ([0 => 1000, 1 => 60, 5 => 40, 6 => 1000] as $minutes => $count) {
        MetricBucket::query()->create([
            'environment_id' => $environment->id,
            'type' => 'request',
            'group_hash' => '',
            'name' => '',
            'resolution' => 'minute',
            'starts_at' => now()->startOfMinute()->subMinutes($minutes),
            'count' => $count,
            'failures' => 5,
            'histogram' => [Histogram::bucketFor(200_000) => $count],
        ]);
    }

    return $environment;
}

beforeEach(fn () => $this->travelTo('2026-05-01 12:00:30'));

it('describes environments, services and queues with numbers', function () {
    $workspace = Workspace::factory()->create();
    $environment = summarizedEnvironment($workspace);
    $service = $environment->services()->sole();
    $queue = $environment->queues()->sole();
    $summary = app(SummaryBuilder::class)->build(zabbixExport($workspace));
    $now = now()->getTimestamp();

    expect($summary['meta'])->toBe(['generatedAt' => $now, 'version' => 1])
        ->and($summary['services'])->toBe([[
            'id' => "service-{$service->id}", 'name' => 'Worker', 'environment' => 'Production', 'project' => 'Shop',
            'status' => 1, 'openWarnings' => 0, 'openCriticals' => 1, 'lastContact' => $now, 'release' => '2.0',
        ]])
        ->and($summary['queues'])->toBe([[
            'id' => "queue-{$queue->id}", 'name' => 'redis:mail', 'environment' => 'Production', 'project' => 'Shop',
            'waiting' => 12, 'oldestDueSeconds' => 40, 'failuresLastHour' => 2,
        ]])
        ->and($summary['environments'][0])->toMatchArray([
            'id' => "environment-{$environment->id}", 'name' => 'Production', 'project' => 'Shop', 'isProduction' => 1,
            'status' => 2, 'openWarnings' => 1, 'openCriticals' => 1, 'lastContact' => $now, 'release' => '1.4.0',
            'requestsPerMinute' => 20.0, 'serverErrorsPerMinute' => 2.0,
        ])
        ->and($summary['environments'][0]['p95Milliseconds'])->toEqualWithDelta(200, 10)
        ->and(json_encode($summary))->not->toContain('Secret error text');
});

it('exports only what the configuration chooses and never another workspace', function () {
    $workspace = Workspace::factory()->create();
    $chosen = summarizedEnvironment($workspace);
    $other = summarizedEnvironment($workspace);
    $foreign = summarizedEnvironment(Workspace::factory()->create());
    $builder = app(SummaryBuilder::class);
    $export = zabbixExport($workspace);
    $names = fn (array $config): array => array_column($builder->build($export->fill(['config' => $config]))['environments'], 'id');

    expect($names([]))->toBe(["environment-{$chosen->id}", "environment-{$other->id}"])
        ->and($names(['projectIds' => [$chosen->project_id, $foreign->project_id]]))->toBe(["environment-{$chosen->id}"])
        ->and($names(['environmentIds' => [$other->id, $foreign->id]]))->toBe(["environment-{$other->id}"]);

    $summary = $builder->build($export->fill(['config' => ['includeServices' => false, 'includeQueues' => false, 'includeRequests' => false]]));

    expect($summary['services'])->toBe([])
        ->and($summary['queues'])->toBe([])
        ->and($summary['environments'][0])->not->toHaveKeys(['requestsPerMinute', 'p95Milliseconds']);
});

it('needs the same number of queries for any number of environments', function () {
    $workspace = Workspace::factory()->create();
    $export = zabbixExport($workspace);
    $countQueries = function () use ($export): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(SummaryBuilder::class)->build($export);

        return count(DB::getQueryLog());
    };
    summarizedEnvironment($workspace);
    $forOne = $countQueries();
    summarizedEnvironment($workspace);
    summarizedEnvironment($workspace);

    expect($countQueries())->toBe($forOne);
});

it('answers with the stored summary and an ETag', function () {
    $workspace = Workspace::factory()->create();
    summarizedEnvironment($workspace);
    $export = zabbixExport($workspace);
    $token = 'export-token-'.$workspace->id;

    $this->withToken($token)->get('/export/zabbix')->assertStatus(503)->assertHeader('Retry-After', '30');
    $this->artisan('exports:summarize')->assertSuccessful();

    DB::enableQueryLog();
    $response = $this->withToken($token)->get('/export/zabbix')->assertOk()->assertJsonPath('meta.version', 1)->assertJsonCount(1, 'services');
    expect(collect(DB::getQueryLog())->pluck('query')->implode(' '))->not->toContain('"events"', '"problems"');

    $this->withToken($token)->get('/export/zabbix', ['If-None-Match' => $response->headers->get('ETag')])
        ->assertStatus(304)->assertContent('');
    expect($export->fresh()->summarized_at->toDateTimeString())->toBe('2026-05-01 12:00:30');
});

it('notes a reading at most once a minute', function () {
    $workspace = Workspace::factory()->create();
    $export = zabbixExport($workspace);
    $read = function () use ($workspace, $export): string {
        $this->withToken('export-token-'.$workspace->id)->get('/export/zabbix');

        return $export->fresh()->last_read_at->toTimeString();
    };

    expect($read())->toBe('12:00:30');
    $this->travel(30)->seconds();
    expect($read())->toBe('12:00:30');
    $this->travel(30)->seconds();
    expect($read())->toBe('12:01:30');
});

it('refuses a missing, wrong or disabled token', function () {
    $workspace = Workspace::factory()->create();
    $export = zabbixExport($workspace);

    $this->get('/export/zabbix')->assertUnauthorized();
    $this->withToken('wrong')->get('/export/zabbix')->assertUnauthorized();
    $export->update(['is_enabled' => false]);
    $this->withToken('export-token-'.$workspace->id)->get('/export/zabbix')->assertUnauthorized();
});
