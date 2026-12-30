<?php

declare(strict_types=1);

use App\Core\Contracts\EventStore;
use App\Core\Data\IncomingEvent;
use App\Core\Enums\EventType;
use App\Core\Enums\MemberRole;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Core\Enums\ServiceStatus;
use App\Core\Enums\Severity;
use App\Models\Environment;
use App\Models\Problem;
use App\Models\Project;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\Office;

beforeEach(function () {
    $this->travelTo('2026-05-05 10:30:20');
    $this->office = Office::open();
    $this->actingAs($this->office->user);
});

function record(Environment $environment, string $name, int $milliseconds, int $count = 1, array $changes = []): void
{
    $events = array_fill(0, $count, new IncomingEvent(...[
        'type' => EventType::Request,
        'occurredAt' => CarbonImmutable::now(),
        'groupKey' => $name,
        'name' => $name,
        'durationMicroseconds' => $milliseconds * 1000,
        'statusCode' => 200,
        ...$changes,
    ]));
    app(EventStore::class)->append($environment, $events);
    $environment->update(['last_event_at' => now()]);
}

function queriesOf(callable $work): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $work();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

it('shows an environment without data as unknown', function () {
    $this->getJson($this->office->url('overview'))
        ->assertOk()
        ->assertJsonPath('data.status', 'unknown')
        ->assertJsonPath('data.environments.0.requestsPerMinute', null)
        ->assertJsonPath('data.environments.0.lastEventAt', null)
        ->assertJsonCount(24, 'data.environments.0.activity');
});

it('summarises the workspace', function () {
    $environment = $this->office->environment;
    record($environment, 'GET /cart', 100, 90);
    record($environment, 'GET /cart', 100, 10, ['statusCode' => 500]);
    record($environment, 'GET /cart', 100, 4, ['occurredAt' => now()->subHours(3)]);
    $silent = Service::factory()->for($environment)->create(['status' => ServiceStatus::Silent]);
    $parent = Problem::factory()->for($environment)->create(['severity' => Severity::Critical, 'service_id' => $silent->id]);
    Problem::factory()->for($environment)->create(['severity' => Severity::Critical, 'parent_id' => $parent->id]);
    Problem::factory()->for($environment)->create();
    Problem::factory()->for($environment)->create(['state' => ProblemState::Resolved]);
    $environment->releases()->create(['version' => '1.2.0', 'deployed_at' => now()]);

    $overview = $this->getJson($this->office->url('overview'))->assertOk()->json('data');

    expect($overview['status'])->toBe('critical')
        ->and($overview['counts'])->toBe(['critical' => 1, 'warning' => 1, 'environments' => 1, 'services' => 1, 'silentServices' => 1])
        ->and($overview['problems'])->toHaveCount(2)
        ->and($overview['problems'][0])->toMatchArray(['id' => $parent->id, 'affected' => 1])
        ->and($overview['releases'][0])->toMatchArray(['version' => '1.2.0', 'deployedAt' => '2026-05-05T10:30:20Z'])
        ->and($overview['environments'][0])->toMatchArray(['projectName' => 'Shop', 'requestsPerMinute' => 1.67, 'errorPercent' => 10])
        ->and($overview['environments'][0]['activity'])->toHaveCount(24)
        ->and($overview['environments'][0]['activity'][23])->toBe(100)
        ->and($overview['environments'][0]['activity'][20])->toBe(4)
        ->and($overview['environments'][0]['failures'][23])->toBe(10)
        ->and($overview['environments'][0]['p95'])->toEqualWithDelta(100, 5);
});

it('orders the environments by urgency', function () {
    $quiet = Environment::factory()->for($this->office->project)->create(['name' => 'Quiet', 'slug' => 'quiet', 'last_event_at' => now()]);
    $worse = Environment::factory()->for($this->office->project)->create(['name' => 'Worse', 'slug' => 'worse', 'last_event_at' => now()]);
    Problem::factory()->for($worse)->create();

    $names = $this->getJson($this->office->url('overview'))->json('data.environments.*.environmentName');

    expect($names)->toBe(['Worse', 'Production', $quiet->name]);
});

it('reads lists with a fixed number of queries', function (string $path) {
    $fill = function (int $times) {
        for ($index = 0; $index < $times; $index++) {
            $project = Project::factory()->for($this->office->workspace)->create();
            $environment = Environment::factory()->for($project)->create();
            $service = Service::factory()->for($environment)->create();
            $problem = Problem::factory()->for($environment)->create(['service_id' => $service->id, 'owner_id' => $this->office->user->id]);
            Problem::factory()->for($environment)->create(['parent_id' => $problem->id]);
            $environment->releases()->create(['version' => "1.{$index}", 'deployed_at' => now()]);
            $service = Service::factory()->for($this->office->environment)->create();
            $service->dependencies()->attach(Service::factory()->for($this->office->environment)->create());
            $queue = $this->office->environment->queues()->create(['connection' => 'redis', 'name' => fake()->unique()->uuid()]);
            $queue->samples()->create(['waiting' => 1, 'oldest_due_seconds' => 1, 'measured_at' => now()]);
            $this->office->member(MemberRole::Member);
        }
    };
    $read = function () use ($path) {
        Cache::flush();

        return queriesOf(fn () => $this->getJson($this->office->url(str_replace('ENV', (string) $this->office->environment->id, $path)))->assertOk());
    };

    $fill(2);
    $read();
    $few = $read();
    $fill(6);

    expect($read())->toBe($few)->toBeLessThan(20);
})->with(['overview', 'problems', 'projects', 'environments/ENV', 'environments/ENV/queues', 'environments/ENV/tasks', 'members']);

it('answers the overview from a short cache that an action ends', function () {
    $problem = Problem::factory()->for($this->office->environment)->create();
    $this->getJson($this->office->url('overview'))->assertJsonPath('data.counts.warning', 1);

    $this->postJson($this->office->url("problems/{$problem->id}/resolve"))->assertOk();

    $this->getJson($this->office->url('overview'))->assertJsonPath('data.counts.warning', 0);
});

it('filters problems', function () {
    $environment = $this->office->environment;
    $mine = Problem::factory()->for($environment)->create(['title' => '100% broken_cart', 'owner_id' => $this->office->user->id, 'severity' => Severity::Critical]);
    $job = Problem::factory()->for($environment)->create(['title' => '1000 broken cart', 'kind' => ProblemKind::FailedJob]);
    $resolved = Problem::factory()->for($environment)->create(['state' => ProblemState::Resolved]);
    $child = Problem::factory()->for($environment)->create(['title' => 'hidden child', 'parent_id' => $mine->id]);
    $ids = fn (string $query): array => $this->getJson($this->office->url("problems?{$query}"))->assertOk()->json('data.*.id');

    expect($ids(''))->toBe([$mine->id, $job->id])
        ->and($ids('state=all'))->toHaveCount(3)
        ->and($ids('state=resolved'))->toBe([$resolved->id])
        ->and($ids('severity=critical'))->toBe([$mine->id])
        ->and($ids('kind=failed_job'))->toBe([$job->id])
        ->and($ids('owner=me'))->toBe([$mine->id])
        ->and($ids('project=office-shop'))->toHaveCount(2)
        ->and($ids('project=other'))->toBe([])
        ->and($ids("environment={$environment->id}"))->toHaveCount(2)
        ->and($ids('search='.urlencode('100%')))->toBe([$mine->id])
        ->and($ids('search=hidden'))->toBe([$child->id]);

    $this->getJson($this->office->url('problems'))->assertJsonPath('meta.counts', ['unresolved' => 2, 'critical' => 1, 'warning' => 1, 'mine' => 1]);
    $this->getJson($this->office->url('problems?state=wrong'))->assertUnprocessable();
    $this->getJson($this->office->url('problems?cursor=wrong'))->assertUnprocessable();
});

it('walks through all problems with the cursor', function () {
    foreach (range(1, 120) as $number) {
        Problem::factory()->for($this->office->environment)->create([
            'severity' => $number % 3 === 0 ? Severity::Critical : Severity::Warning,
            'last_seen_at' => now()->subMinutes(intdiv($number, 4)),
        ]);
    }

    $seen = [];
    $cursor = null;

    do {
        $page = $this->getJson($this->office->url('problems?cursor='.$cursor))->assertOk()->json();
        $seen = [...$seen, ...array_column($page['data'], 'id')];
        $cursor = $page['meta']['nextCursor'];
    } while ($cursor !== null);

    expect($seen)->toHaveCount(120)->and(array_unique($seen))->toHaveCount(120);
});

it('shows a problem with its histogram and events', function () {
    $environment = $this->office->environment;
    record($environment, 'RuntimeException: broken', 0, 3, [
        'type' => EventType::Exception, 'groupKey' => 'broken', 'statusCode' => null, 'durationMicroseconds' => null,
    ]);
    $problem = Problem::factory()->for($environment)->create([
        'fingerprint' => 'exception:'.hash('xxh128', 'broken'),
        'context' => [
            'message' => 'broken', 'line' => '12', 'secret' => 'never shown',
            'trace' => [['file' => 'app/Cart.php:12', 'source' => 'add', 'code' => ['12' => 'return;'], 'isApplication' => true]],
            'facts' => [['label' => 'Host', 'value' => 'web-1']],
        ],
    ]);
    $problem->activities()->create(['type' => 'commented', 'user_id' => $this->office->user->id, 'data' => ['text' => 'hello'], 'created_at' => now()]);
    $child = Problem::factory()->for($environment)->create(['parent_id' => $problem->id]);

    $detail = $this->getJson($this->office->url("problems/{$problem->id}"))->assertOk()->json('data');

    expect($detail['histogram'])->toHaveCount(48)
        ->and($detail['histogram'][47])->toBe(['startsAt' => '2026-05-05T10:00:00Z', 'count' => 3])
        ->and($detail['context'])->toBe([
            'message' => 'broken', 'line' => 12,
            'trace' => [['file' => 'app/Cart.php:12', 'source' => 'add', 'code' => ['12' => 'return;'], 'isApplication' => true]],
            'facts' => [['label' => 'Host', 'value' => 'web-1']],
        ])
        ->and($detail['activities'][0])->toMatchArray(['type' => 'commented', 'data' => ['text' => 'hello']])
        ->and($detail['children'][0]['id'])->toBe($child->id)
        ->and($detail['can'])->toBe(['act' => true, 'createIssue' => false, 'proposeFix' => false]);

    $this->getJson($this->office->url("problems/{$child->id}"))->assertJsonPath('data.parent.id', $problem->id)->assertJsonPath('data.context', []);
    $this->getJson($this->office->url("problems/{$problem->id}/events"))->assertJsonCount(3, 'data')->assertJsonPath('meta.nextCursor', null);
});

it('reads metrics from buckets', function (string $range, int $points, int $seconds) {
    record($this->office->environment, 'GET /cart', 200, 95);
    record($this->office->environment, 'GET /slow', 4000, 5, ['statusCode' => 503]);
    $this->office->environment->releases()->create(['version' => '2.0', 'deployed_at' => now()->subMinutes(5)]);
    DB::table('events')->delete();

    $series = $this->getJson($this->office->url("environments/{$this->office->environment->id}/metrics?type=request&range={$range}"))->assertOk()->json('data');

    expect($series['resolutionSeconds'])->toBe($seconds)
        ->and($series['points'])->toHaveCount($points)
        ->and($series['totals']['count'])->toBe(100)
        ->and($series['totals']['failures'])->toBe(5)
        ->and($series['totals']['averageMs'])->toEqualWithDelta(390, 0.1)
        ->and($series['totals']['p95'])->toEqualWithDelta(200, 10)
        ->and($series['points'][$points - 1]['count'])->toBe(100)
        ->and($series['points'][0])->toMatchArray(['count' => 0, 'p95' => null])
        ->and($series['releases'][0]['version'])->toBe('2.0');
})->with([['1h', 60, 60], ['24h', 96, 900], ['7d', 168, 3600], ['30d', 180, 14400]]);

it('compares groups', function (string $sort, array $order) {
    record($this->office->environment, 'GET /cart', 200, 20);
    record($this->office->environment, 'GET /slow', 4000, 5);
    record($this->office->environment, 'GET /broken', 10, 7, ['statusCode' => 500]);
    $url = $this->office->url("environments/{$this->office->environment->id}/groups?type=request&range=24h&sort={$sort}");

    $rows = $this->getJson($url)->assertOk()->json('data');

    expect(array_column($rows, 'name'))->toBe($order);
    $slow = collect($rows)->firstWhere('name', 'GET /slow');
    expect($slow)->toMatchArray(['count' => 5, 'failures' => 0, 'averageMs' => 4000, 'lastSeenAt' => '2026-05-05T10:30:20Z', 'groupHash' => hash('xxh128', 'GET /slow')])
        ->and($slow['p95'])->toEqualWithDelta(4000, 200);
    $this->getJson($url.'&search=SLOW')->assertJsonCount(1, 'data');
})->with([
    ['count', ['GET /cart', 'GET /broken', 'GET /slow']],
    ['failures', ['GET /broken', 'GET /cart', 'GET /slow']],
    ['p95', ['GET /slow', 'GET /cart', 'GET /broken']],
]);

it('pages through groups', function () {
    foreach (range(1, 60) as $number) {
        record($this->office->environment, "GET /{$number}", 10);
    }
    $url = $this->office->url("environments/{$this->office->environment->id}/groups");
    $first = $this->getJson($url)->assertJsonCount(50, 'data')->json();
    $second = $this->getJson("{$url}?cursor={$first['meta']['nextCursor']}")->assertJsonCount(10, 'data')->json();

    expect($second['meta']['nextCursor'])->toBeNull()
        ->and(array_intersect(array_column($first['data'], 'name'), array_column($second['data'], 'name')))->toBe([]);
});

it('filters events and shows the trace of one', function () {
    $environment = $this->office->environment;
    record($environment, 'GET /cart', 12, 55, ['traceId' => 'other']);
    record($environment, 'GET /broken', 12, 1, ['statusCode' => 502, 'traceId' => 'trace', 'payload' => ['method' => 'GET']]);
    record($environment, 'Broken: no', 0, 1, ['type' => EventType::Exception, 'traceId' => 'trace', 'statusCode' => null]);
    $url = $this->office->url("environments/{$environment->id}/events");

    $first = $this->getJson("{$url}?type=request")->assertJsonCount(50, 'data')->json();
    $this->getJson("{$url}?type=request&cursor={$first['meta']['nextCursor']}")->assertJsonCount(6, 'data');
    $failed = $this->getJson("{$url}?status=failed")->assertJsonCount(1, 'data')->json('data.0');
    $this->getJson("{$url}?status=5xx")->assertJsonCount(1, 'data');
    $this->getJson("{$url}?status=200&group=".hash('xxh128', 'GET /broken'))->assertJsonCount(0, 'data');

    $this->getJson($this->office->url("events/{$failed['id']}"))
        ->assertOk()
        ->assertJsonPath('data.durationMs', 12)
        ->assertJsonPath('data.payload.method', 'GET')
        ->assertJsonCount(1, 'data.related')
        ->assertJsonPath('data.related.0.type', 'exception');
});

it('judges queues and tasks', function () {
    $environment = $this->office->environment;
    $queue = fn (string $name, array $values) => $environment->queues()->create(['connection' => 'redis', 'name' => $name, 'measured_at' => now(), ...$values]);
    $queue('a', []);
    $queue('b', ['oldest_due_seconds' => 400]);
    $queue('c', ['oldest_due_seconds' => 1000]);
    $queue('d', ['measured_at' => now()->subHour()]);
    $queue('e', ['measured_at' => null]);
    record($environment, 'SendMail', 10, 2, ['type' => EventType::JobAttempt, 'status' => 'failed', 'statusCode' => null, 'payload' => ['connection' => 'redis', 'queue' => 'a']]);
    $task = fn (string $name, array $values) => $environment->scheduledTasks()->create(['group_hash' => $name, 'name' => $name, 'cron' => '* * * * *', ...$values]);
    $task('a', ['last_status' => 'processed', 'last_run_at' => now(), 'last_duration_us' => 1500]);
    $task('b', ['last_status' => 'failed', 'last_run_at' => now(), 'consecutive_failures' => 1]);
    $task('c', ['last_status' => 'failed', 'last_run_at' => now(), 'consecutive_failures' => 3]);
    $task('d', ['last_status' => 'processed', 'last_run_at' => now(), 'next_due_at' => now()->subHour()]);
    $task('e', []);

    $queues = $this->getJson($this->office->url("environments/{$environment->id}/queues"))->json('data');
    $tasks = $this->getJson($this->office->url("environments/{$environment->id}/tasks"))->json('data');

    expect(array_column($queues, 'status'))->toBe(['ok', 'warning', 'critical', 'silent', 'unknown'])
        ->and($queues[0]['failuresLastHour'])->toBe(2)
        ->and(array_column($tasks, 'status'))->toBe(['ok', 'warning', 'critical', 'warning', 'unknown'])
        ->and($tasks[0]['lastDurationMs'])->toEqual(1.5);
});
