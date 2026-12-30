<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Export;
use App\Models\Queue;
use App\Models\Service;
use App\Modules\Export\Zabbix\SummaryBuilder;
use App\Modules\Export\Zabbix\ZabbixExporter;

function zabbixTemplate(string $kind): string
{
    return (string) file_get_contents(resource_path("zabbix/template-{$kind}.yaml"));
}

it('ships a template for reading and for receiving with the same items', function () {
    $keys = function (string $kind): array {
        preg_match_all("/^ +key: '(monitor\.[^']+)'$/m", zabbixTemplate($kind), $matches);

        return $matches[1];
    };

    expect($keys('push'))->toBe($keys('http'))
        ->and($keys('http'))->toContain(ZabbixExporter::ITEM_KEY)
        ->and(zabbixTemplate('http'))->toContain('type: HTTP_AGENT', '{$MONITOR.URL}/export/zabbix')
        ->and(zabbixTemplate('push'))->toContain('type: TRAP');
});

it('uses every number a summary holds and nothing else', function (string $kind) {
    $environment = Environment::factory()->create(['last_event_at' => now()]);
    Service::factory()->for($environment)->create();
    Queue::query()->create(['environment_id' => $environment->id, 'connection' => 'redis', 'name' => 'mail']);
    $export = new Export(['workspace_id' => $environment->project->workspace_id, 'config' => []]);
    $summary = app(SummaryBuilder::class)->build($export);
    $names = ['id', 'name', 'project', 'environment', 'isProduction'];

    foreach (['environments', 'services', 'queues'] as $list) {
        preg_match_all("/\\\$\.{$list}\[\?\(@\.id==''\{#\w+\.ID\}''\)\]\.(\w+)\.first\(\)/", zabbixTemplate($kind), $matches);
        $exported = array_diff(array_keys($summary[$list][0]), $names);

        $read = array_diff($matches[1], ['p95Milliseconds']);

        expect(collect($read)->sort()->values()->all())->toBe(collect($exported)->sort()->values()->all());
    }
})->with(['http', 'push']);

it('enables one trigger only', function (string $kind) {
    $template = zabbixTemplate($kind);

    expect(substr_count($template, 'expression:') - substr_count($template, 'status: DISABLED'))->toBe(1);
})->with(['http', 'push']);
