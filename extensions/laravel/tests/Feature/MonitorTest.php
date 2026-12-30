<?php

declare(strict_types=1);

use Monitor\Laravel\Facades\Monitor;
use Monitor\Laravel\Recording\Recorder;

function sentRecords(object $test): array
{
    app(Recorder::class)->flush();

    return $test->delivery()->records();
}

it('records an event with plain attributes', function (): void {
    Monitor::event('order.paid', ['total' => 12.5, 'at' => new DateTimeImmutable('2026-01-02T03:04:05Z'), 'service' => app(), 'nested' => ['a' => 1]]);

    [$record] = sentRecords($this);

    expect($record)->toMatchArray(['t' => 'monitor-event', 'type' => 'custom', 'name' => 'order.paid', 'release' => 'v1'])
        ->and($record['attributes']['total'])->toBe(12.5)
        ->and($record['attributes']['at'])->toBe('2026-01-02T03:04:05+00:00')
        ->and($record['attributes']['service'])->toStartWith('[')
        ->and($record['attributes']['nested'])->toBe(['a' => 1]);
});

it('measures a callback and returns its result', function (): void {
    expect(Monitor::measure('import', fn (): string => 'done'))->toBe('done');

    expect(sentRecords($this)[0])->toMatchArray(['name' => 'import', 'status' => 'processed'])->toHaveKey('durationMs');
});

it('measures a failing callback and passes the exception on', function (): void {
    expect(fn () => Monitor::measure('import', fn () => throw new DomainException('No file')))->toThrow(DomainException::class);
    expect(sentRecords($this)[0]['status'])->toBe('failed');
});

it('sends a heartbeat in a tight loop only as often as needed', function (): void {
    foreach (range(1, 50) as $ignored) {
        Monitor::heartbeat('importer', 60);
    }

    expect(sentRecords($this))->toHaveCount(1)
        ->and($this->delivery()->records()[0])->toMatchArray(['t' => 'monitor-heartbeat', 'service' => 'importer', 'expectedEverySeconds' => 60, 'release' => 'v1'])->toHaveKey('sentAt');
});

it('lets the application change and drop records', function (): void {
    Monitor::beforeSend(function (array $record): ?array {
        if ($record['name'] === 'drop') {
            return null;
        }

        return [...$record, 'name' => 'changed'];
    });
    Monitor::event('drop');
    Monitor::event('keep');

    expect(array_column(sentRecords($this), 'name'))->toBe(['changed']);
});

it('drops a record when the callback fails, because it may hold private data', function (): void {
    Monitor::beforeSend(fn () => throw new RuntimeException('Broken callback'));
    Monitor::event('order.paid');

    expect(sentRecords($this))->toBe([]);
});

it('does not record what happens while it sends', function (): void {
    Monitor::beforeSend(function (array $record): array {
        Monitor::event('endless');

        return $record;
    });
    Monitor::event('order.paid');

    expect(sentRecords($this))->toHaveCount(1);
});

it('keeps a long process within a fixed memory', function (): void {
    foreach (range(1, 5_000) as $number) {
        Monitor::event('step', ['number' => $number]);
        expect((fn (): int => count($this->records))->call(app(Recorder::class)))->toBeLessThanOrEqual(500);
    }

    expect(sentRecords($this))->toHaveCount(5_000);
});

it('drops what does not fit into one request', function (): void {
    $this->restart(isWeb: true);

    foreach (range(1, 600) as $ignored) {
        Monitor::event('step');
    }

    expect(sentRecords($this))->toHaveCount(500);
});

it('survives broken text and values', function (): void {
    Monitor::event("broken \xB1\x31", ['number' => NAN]);

    expect(sentRecords($this))->toHaveCount(1);
});
