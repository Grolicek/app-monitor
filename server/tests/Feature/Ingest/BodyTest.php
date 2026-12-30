<?php

declare(strict_types=1);

use App\Models\Event;
use Tests\Feature\Ingest\Machine;

beforeEach(function (): void {
    $this->machine = Machine::create($this);
    $this->path = '/api/v1/ingest/events';
});

it('reads a compressed body', function (): void {
    $body = gzencode(json_encode(['events' => [['type' => 'custom', 'name' => 'import']]]));

    $this->machine->post($this->path, $body, headers: ['Content-Encoding' => 'gzip'])->assertAccepted()->assertJson(['accepted' => 1]);
});

it('stops a decompression bomb at the limit', function (): void {
    config(['monitor.ingest.maximum_bytes' => 1_000_000]);
    $deflate = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 9]);
    $bomb = '';

    for ($megabyte = 0; $megabyte < 200; $megabyte++) {
        $bomb .= deflate_add($deflate, str_repeat('0', 1_000_000), ZLIB_NO_FLUSH);
    }

    $bomb .= deflate_add($deflate, '', ZLIB_FINISH);
    $before = memory_get_peak_usage();

    $this->machine->post($this->path, $bomb, headers: ['Content-Encoding' => 'gzip'])
        ->assertStatus(413)
        ->assertJson(['stop' => false]);

    expect(memory_get_peak_usage() - $before)->toBeLessThan(30_000_000);
});

it('refuses a plain body over the limit', function (): void {
    config(['monitor.ingest.maximum_bytes' => 100]);

    $this->machine->post($this->path, ['events' => [str_repeat('x', 200)]])->assertStatus(413);
});

it('refuses a body whose structure needs far more memory than its size', function (): void {
    $body = gzencode('{"events":['.implode(',', array_fill(0, 250_000, '{"a":1}')).']}');

    $this->machine->post($this->path, $body, headers: ['Content-Encoding' => 'gzip'])->assertStatus(413);
});

it('refuses broken bodies', function (string $body, string $encoding, int $status): void {
    $this->machine->post($this->path, $body, headers: ['Content-Encoding' => $encoding])->assertStatus($status);

    expect(Event::query()->count())->toBe(0);
})->with([
    'no JSON' => ['hello', '', 400],
    'empty' => ['', '', 400],
    'a number' => ['5', '', 400],
    'too deep' => [str_repeat('[', 100).str_repeat(']', 100), '', 400],
    'no gzip' => ['{"events":[]}', 'gzip', 400],
    'cut gzip' => [fn (): string => substr(gzencode('{"events":[]}'), 0, -12), 'gzip', 400],
    'other encoding' => ['{"events":[]}', 'br', 415],
]);

it('replaces broken characters and removes null bytes', function (): void {
    $body = "{\"events\":[{\"type\":\"custom\",\"name\":\"a\xff b\\u0000c\",\"attributes\":{\"k\\u0000ey\":\"v\\u0000\"}}]}";

    $this->machine->post($this->path, $body)->assertAccepted()->assertJson(['accepted' => 1]);

    expect(Event::query()->sole())->name->toBe("a\u{FFFD} bc")->payload->toBe(['key' => 'v']);
});
