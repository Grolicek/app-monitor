<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\Service;
use App\Modules\Ingest\Reading\BatchRepair;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Ingest\Machine;

beforeEach(function (): void {
    $this->machine = Machine::create($this);
    $this->relay = function (string ...$messages) {
        $token = $this->machine->post('/api/agent-auth', '{}')->assertOk()->json('token');

        return $this->machine->post(
            '/api/ingest/nightwatch',
            gzencode('{"records":['.implode(',', $messages).']}'),
            $token,
            ['Content-Encoding' => 'gzip'],
        );
    };
    $this->job = fn (string $name): string => json_encode(Machine::record('job-attempt', ['name' => $name]));
});

it('keeps the other messages of a batch with a broken one', function (string $broken): void {
    Log::spy();
    $heartbeat = '{"t":"monitor-heartbeat","service":"importer","expectedEverySeconds":60}';

    ($this->relay)(($this->job)('First').','.($this->job)('Second'), $broken, $heartbeat, ($this->job)('Last'))
        ->assertAccepted()->assertJson(['accepted' => 4]);

    expect(Event::query()->orderBy('id')->pluck('name')->all())->toBe(['First', 'Second', 'Last'])
        ->and(Service::query()->sole()->name)->toBe('importer');
    Log::shouldHaveReceived('warning')->once();
})->with([
    'cut in a text' => ['{"v":1,"t":"job-attempt","name":"Cut'],
    'cut in an object' => ['{"v":1,"t":"job-attempt","payload":{"a":[1,2'],
    'closed too often' => ['{"v":1,"t":"job-attempt"}}]'],
    'no JSON at all' => ['hello "there { ['],
    'only half a start' => ['{"v":1'],
    'empty' => [''],
    'nested too deep' => [fn (): string => '{"t":"monitor-event","name":'.str_repeat('[', 60).str_repeat(']', 60).'}'],
]);

it('does not take a text that looks like a record for one', function (): void {
    $sly = ($this->job)('Say ,{"v":1,"t":"job-attempt","name":"Forged"} loudly');

    ($this->relay)($sly, '{"v":1,"t":')->assertAccepted()->assertJson(['accepted' => 1]);

    expect(Event::query()->sole()->name)->toContain('Forged')->toStartWith('Say');
});

it('refuses a batch without any readable record', function (): void {
    ($this->relay)('{"v":1,"t":"job-attempt"', '{{{')->assertStatus(400);
    ($this->relay)('hello')->assertStatus(400);
});

it('repairs a large hostile batch in linear time', function (): void {
    $hostile = '{"records":['.implode(',', array_fill(0, 150_000, '{"t":"'.str_repeat('\\"{', 20))).']}';
    $startedAt = hrtime(true);

    expect((new BatchRepair)->records($hostile, 32))->toBe([])
        ->and((hrtime(true) - $startedAt) / 1e9)->toBeLessThan(10);
});

it('stays strict for a sender that writes its own JSON', function (): void {
    $this->machine->post('/api/v1/ingest/events', '{"events":[{"type":"custom","name":"a"},]}')->assertStatus(400);
});
