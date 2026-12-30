<?php

declare(strict_types=1);

use App\Core\Http\HostResolver;
use App\Models\Export;
use App\Models\Workspace;
use App\Modules\Export\Jobs\PushSummary;
use App\Modules\Export\Zabbix\SenderPacket;
use App\Modules\Export\Zabbix\ZabbixExporter;
use App\Modules\Export\Zabbix\ZabbixSender;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FixedHostResolver;
use Tests\Support\LocalServer;

it('frames a packet with a little endian length', function () {
    expect(bin2hex(SenderPacket::encode(str_repeat('a', 258))))->toStartWith('5a42584401'.'02010000'.'00000000'.'6161')
        ->and(bin2hex(SenderPacket::encode('ž')))->toBe('5a42584401'.'02000000'.'00000000'.'c5be');
});

it('refuses an answer that is not of the protocol', function (string $header) {
    SenderPacket::answerLength($header);
})->with(['HTTP/1.1 400 B', '', "ZBXD\x01\xFF\xFF\xFF\xFF\0\0\0\0"])->throws(RuntimeException::class);

it('sends the whole summary as one value', function () {
    $server = new LocalServer('zabbix-receiver.php', 'processed: 1; failed: 0; total: 1; seconds spent: 0.000055');
    $export = new Export(['config' => ['pushHost' => 'localhost', 'pushPort' => $server->port, 'pushHostName' => 'Applications']]);
    $summary = ['meta' => ['generatedAt' => 1], 'services' => [['name' => str_repeat('ž', 60000)]]];
    app(ZabbixExporter::class)->push($export, $summary);

    $packet = base64_decode($server->received(), true);
    $body = json_decode(substr($packet, 13), true);

    expect(bin2hex(substr($packet, 0, 5)))->toBe('5a42584401')
        ->and(unpack('V', $packet, 5)[1])->toBe(strlen($packet) - 13)
        ->and($body['request'])->toBe('sender data')
        ->and($body['data'][0])->host->toBe('Applications')->key->toBe('monitor.summary')
        ->and(json_decode($body['data'][0]['value'], true))->toBe($summary);
});

it('fails when Zabbix does not know the item', function () {
    $server = new LocalServer('zabbix-receiver.php', 'processed: 0; failed: 1; total: 1; seconds spent: 0.000055');

    app(ZabbixSender::class)->send('localhost', $server->port, 'Applications', 'monitor.summary', '{}');
})->throws(RuntimeException::class, 'did not accept');

it('never connects to a forbidden address', function () {
    $this->app->instance(HostResolver::class, new FixedHostResolver(['zabbix.example.com' => ['169.254.169.254']]));

    app(ZabbixSender::class)->send('zabbix.example.com', 10051, 'Applications', 'monitor.summary', '{}');
})->throws(InvalidArgumentException::class, 'never allowed');

it('pushes only an export with a receiver and survives a failure', function () {
    $workspace = Workspace::factory()->create();
    $create = fn (string $name, array $config) => Export::query()->create([
        'workspace_id' => $workspace->id, 'type' => 'zabbix', 'name' => $name, 'config' => $config,
        'token_hash' => hash('sha256', $name), 'token_hint' => 'hint',
    ]);
    $create('read', []);
    $pushed = $create('push', ['pushHost' => '169.254.169.254', 'pushHostName' => 'Applications']);
    Queue::fake();
    $this->artisan('exports:summarize')->assertSuccessful();

    expect(Queue::pushed(PushSummary::class)->pluck('exportId')->all())->toBe([$pushed->id]);

    Log::shouldReceive('warning')->once();
    app()->call([new PushSummary($pushed->id), 'handle']);
});
