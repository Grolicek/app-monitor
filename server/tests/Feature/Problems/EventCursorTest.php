<?php

declare(strict_types=1);

namespace Tests\Feature\Problems;

use App\Core\Enums\EventType;
use App\Core\Enums\ProblemKind;
use App\Models\Environment;
use App\Models\Event;
use App\Models\Problem;
use App\Modules\Problems\Evaluation\EvaluationState;
use App\Modules\Problems\Evaluation\EventCursor;
use App\Modules\Problems\Evaluation\EventGroup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use PDO;
use Tests\TestCase;

require_once __DIR__.'/helpers.php';

/**
 * A connection of its own that commits, unlike the connection of the test.
 */
function writer(): PDO
{
    $config = config('database.connections.pgsql');

    return new PDO(
        "pgsql:host={$config['host']};port={$config['port']};dbname={$config['database']}",
        $config['username'],
        $config['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
}

function committedEnvironment(TestCase $test): Environment
{
    $writer = writer();
    $workspaceId = $writer->query("insert into workspaces (name, slug) values ('Cursor', 'cursor-'||gen_random_uuid()) returning id")->fetchColumn();
    $projectId = $writer->query("insert into projects (workspace_id, name, slug) values ({$workspaceId}, 'p', 'p') returning id")->fetchColumn();
    $id = $writer->query("insert into environments (project_id, name, slug, token_hash, token_hint) values ({$projectId}, 'e', 'e', md5(random()::text), 'a') returning id")->fetchColumn();
    (fn () => $this->beforeApplicationDestroyed(
        fn () => $writer->exec("delete from workspaces where id = {$workspaceId}"),
    ))->call($test);

    return Environment::query()->findOrFail($id);
}

function write(PDO $connection, Environment $environment, string $name): void
{
    $connection->exec("insert into events (environment_id, type, group_hash, name, occurred_at) values ({$environment->id}, 'exception', md5('{$name}'), '{$name}', now())");
}

/**
 * @return array<string, int>
 */
function read(Environment $environment): array
{
    $groups = DB::transaction(fn (): array => app(EventCursor::class)->advance($environment, EventCursor::EXCEPTIONS, EventType::Exception));

    return array_column(array_map(fn (EventGroup $group): array => [$group->latest->name, $group->count], $groups), 1, 0);
}

it('reads the events of a batch that ends after a later one', function (): void {
    $environment = committedEnvironment($this);
    [$slow, $fast] = [writer(), writer()];
    $slow->beginTransaction();
    write($slow, $environment, 'slow');
    $slow->exec('savepoint inner_step');
    write($slow, $environment, 'slow');
    write($fast, $environment, 'fast');
    $startedAt = hrtime(true);

    expect(read($environment))->toBe(['fast' => 1])
        ->and((hrtime(true) - $startedAt) / 1e9)->toBeLessThan(1)
        ->and(read($environment))->toBe([]);

    write($fast, $environment, 'second');
    expect(read($environment))->toBe(['second' => 1])->and(read($environment))->toBe([]);

    $slow->commit();
    expect(read($environment))->toBe(['slow' => 2])->and(read($environment))->toBe([]);
});

it('forgets a batch that never ends', function (): void {
    $environment = committedEnvironment($this);
    [$stuck, $fast] = [writer(), writer()];
    $stuck->beginTransaction();
    write($stuck, $environment, 'stuck');

    foreach (['one', 'two', 'three'] as $name) {
        write($fast, $environment, $name);
        expect(read($environment))->toBe([$name => 1]);
    }

    $stuck->rollBack();
    expect(read($environment))->toBe([]);
});

it('continues after the database was restored into another server', function (): void {
    $environment = committedEnvironment($this);
    $writer = writer();
    write($writer, $environment, 'before');
    expect(read($environment))->toBe(['before' => 1]);

    $writer->exec("update events set written_by = '900000000000' where environment_id = {$environment->id}");
    EvaluationState::of($environment)->update(['exception_snapshot' => '900000000001:900000000001:']);
    write($writer, $environment, 'after');

    expect(read($environment))->toBe(['after' => 1])
        ->and(read($environment))->toBe([])
        ->and(Event::query()->whereNotNull('written_by')->where('environment_id', $environment->id)->count())->toBe(0);

    write($writer, $environment, 'later');
    expect(read($environment))->toBe(['later' => 1]);
});

it('survives attributes that are no text', function (EventType $type, array $payload): void {
    Exceptions::fake();
    startOn();
    $environment = environment();
    events($environment, $type, status: 'failed', group: 'bad', payload: $payload);
    events($environment, $type, status: 'failed', group: 'good');
    evaluate($environment);

    expect(Problem::query()->count())->toBe(2);
    Exceptions::assertNothingReported();

    events($environment, $type, status: 'failed', group: 'next', payload: $payload);
    evaluate($environment);
    expect(Problem::query()->count())->toBe(3);
})->with([EventType::JobAttempt, EventType::Exception])->with([
    [['queue' => ['a'], 'attempt' => ['b' => 1], 'originName' => ['a']]],
    [['message' => ['a'], 'line' => ['a'], 'file' => ['a'], 'class' => ['a'], 'exceptionClass' => ['a'], 'trace' => 'a']],
    [['attempt' => true, 'queue' => 1.5, 'origin' => ['job'], 'exceptions' => ['a']]],
]);

it('skips one group that cannot be stored and reads on', function (): void {
    Exceptions::fake();
    startOn();
    $environment = environment();
    DB::statement("alter table problems add constraint refuse check (title <> 'bad')");
    events($environment, EventType::Exception, group: 'bad');
    events($environment, EventType::Exception, group: 'good');
    evaluate($environment);
    events($environment, EventType::Exception, group: 'next');
    evaluate($environment);

    expect(Problem::query()->where('kind', ProblemKind::Exception)->orderBy('id')->pluck('title')->all())->toBe(['good', 'next']);
    Exceptions::assertReportedCount(1);
});
