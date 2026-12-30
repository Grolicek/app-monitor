<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\MetricBucket;
use App\Models\Queue;
use App\Models\ScheduledTask;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Ingest\Machine;

beforeEach(function (): void {
    $this->machine = Machine::create($this);
});

function decodedSize(int $bytes, array $record): string
{
    $entry = json_encode($record, JSON_UNESCAPED_SLASHES);

    return gzencode('{"records":['.implode(',', array_fill(0, intdiv($bytes, strlen($entry) + 1), $entry)).']}');
}

it('stores a batch again when its first try ended in the middle', function (): void {
    $records = [
        Machine::record('exception'),
        ['t' => 'monitor-queues', 'measuredAt' => now()->toIso8601String(), 'queues' => [['connection' => 'a', 'name' => 'b']]],
    ];
    Schema::rename('queue_samples', 'queue_samples_away');

    $this->machine->sendRecords($records)->assertServerError();
    expect(Event::query()->count())->toBe(0)
        ->and(MetricBucket::query()->count())->toBe(0)
        ->and(DB::table('ingest_receipts')->count())->toBe(0);

    Schema::rename('queue_samples_away', 'queue_samples');
    $this->machine->sendRecords($records)->assertAccepted()->assertJson(['accepted' => 2]);
    $this->machine->sendRecords($records)->assertAccepted()->assertJson(['accepted' => 0]);
    expect(Event::query()->count())->toBe(1)->and(Queue::query()->count())->toBe(1);
});

it('leaves no receipt outside the database', function (): void {
    $records = [Machine::record('exception')];
    $this->machine->sendRecords($records)->assertJson(['accepted' => 1]);
    DB::table('ingest_receipts')->delete();

    $this->machine->sendRecords($records)->assertJson(['accepted' => 1]);
});

it('forgets a receipt after ten minutes', function (): void {
    $records = [['t' => 'monitor-heartbeat', 'service' => 'a']];
    $this->machine->sendRecords($records)->assertJson(['accepted' => 1]);
    $this->travel(9)->minutes();
    $this->machine->sendRecords($records)->assertJson(['accepted' => 0]);
    $this->travel(1)->minutes();
    $this->machine->sendRecords($records)->assertJson(['accepted' => 1]);

    $this->travel(11)->minutes();
    $this->artisan('monitor:prune')->assertSuccessful();
    expect(DB::table('ingest_receipts')->count())->toBe(0);
});

it('stores six megabytes of small records in little memory', function (array $record): void {
    ini_set('memory_limit', '512M');
    $body = decodedSize(6_000_000, [...$record, 'timestamp' => time() - 1]);
    $token = $this->machine->post('/api/agent-auth', '{}')->json('token');
    gc_collect_cycles();
    memory_reset_peak_usage();
    $before = memory_get_usage();

    $accepted = $this->machine->post('/api/ingest/nightwatch', $body, $token, ['Content-Encoding' => 'gzip'])->assertAccepted()->json('accepted');
    $megabytes = (memory_get_peak_usage() - $before) / 1e6;

    expect($accepted)->toBeGreaterThan(10_000)->and($megabytes)->toBeLessThan(80);
})->with([
    'log' => [['t' => 'log', 'trace_id' => 'a', 'level' => 'warning', 'message' => 'Row skipped']],
    'log with details' => [[
        'v' => 1, 't' => 'log', 'deploy' => 'v1', 'server' => 'web-1', '_group' => 'fcc2d4b1', 'trace_id' => '9cbcda44-c558-44fc-b5e8-30c81b0171d1',
        'execution_source' => 'job', 'execution_id' => 'x', 'execution_preview' => 'App\\Jobs\\Import', 'level' => 'warning', 'message' => 'Row skipped',
    ]],
    'task' => [['t' => 'scheduled-task', 'name' => 'report', 'cron' => '* * * * *', 'timezone' => 'UTC', 'status' => 'processed']],
]);

it('applies more tasks than one statement can name', function (): void {
    $records = array_map(fn (int $number): array => Machine::record('scheduled-task', ['name' => "task {$number}", 'deploy' => "v{$number}"]), range(1, 700));
    $this->machine->sendRecords($records)->assertAccepted()->assertJson(['accepted' => 700]);

    expect(ScheduledTask::query()->count())->toBe(500)->and($this->machine->environment->releases()->count())->toBe(20);
});
