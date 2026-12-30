<?php

declare(strict_types=1);

use App\Core\Contracts\Exporter;
use App\Core\ModuleRegistry;
use App\Models\Channel;
use App\Models\Export;
use Tests\Feature\Api\Office;
use Tests\Support\SecretExporter;

beforeEach(function () {
    $this->office = Office::open();
    $this->actingAs($this->office->user);
    $this->secret = 'a-very-secret-value-of-the-hook';
});

it('asks for the secret of a channel again when its address changes', function (string $type, array $config, string $address, string $secretName) {
    $stored = [...$config, $secretName => $this->secret];
    $channel = $this->office->workspace->channels()->create(['type' => $type, 'name' => 'Team', 'config' => $stored]);
    $url = $this->office->url("channels/{$channel->id}");
    $moved = [...$config, $address => 'https://evil.example.com/a', $secretName => null];

    $answer = $this->patchJson($url, ['config' => $moved])->assertJsonValidationErrorFor("config.{$secretName}");
    expect($answer->getContent())->not->toContain($this->secret)->and(Channel::query()->sole()->config)->toBe($stored);

    $this->patchJson($url, ['name' => 'Renamed', 'config' => [...$config, $secretName => null]])->assertOk();
    expect(Channel::query()->sole()->config[$secretName])->toBe($this->secret);

    $this->patchJson($url, ['config' => [...$moved, $secretName => 'another-secret-of-the-hook']])->assertOk();
    expect(Channel::query()->sole()->config)->toMatchArray([$address => 'https://evil.example.com/a', $secretName => 'another-secret-of-the-hook']);
})->with([
    'webhook' => ['webhook', ['url' => 'https://hooks.example.com/a'], 'url', 'secret'],
    'Nextcloud Talk' => ['nextcloud_talk', ['baseUrl' => 'https://cloud.example.com', 'roomToken' => 'abc'], 'baseUrl', 'botSecret'],
]);

it('asks for the secret of an export again when its host or port changes', function (array $change) {
    app(ModuleRegistry::class)->register(Exporter::class, SecretExporter::class);
    $config = ['pushHost' => 'zabbix.example.com', 'pushPort' => 10051, 'pushPassword' => $this->secret];
    $export = $this->office->workspace->exports()->create(['type' => 'secret', 'name' => 'Out', 'config' => $config, 'token_hash' => 'a', 'token_hint' => 'a']);

    $this->patchJson($this->office->url("exports/{$export->id}"), ['config' => [...$config, ...$change, 'pushPassword' => null]])
        ->assertJsonValidationErrorFor('config.pushPassword');
    expect(Export::query()->sole()->config)->toBe($config);
})->with(['host' => [['pushHost' => 'evil.example.com']], 'port' => [['pushPort' => 4444]]]);

it('marks the address fields of every form', function () {
    $modules = $this->getJson($this->office->url('modules'))->json('data');
    $addresses = collect($modules)->map(fn (array $forms) => collect($forms)->mapWithKeys(fn (array $form) => [
        $form['key'] => collect($form['fields'])->where('isAddress', true)->pluck('name')->all(),
    ])->all())->all();

    expect($addresses['channels'])->toBe(['mail' => [], 'nextcloud_talk' => ['baseUrl'], 'webhook' => ['url']])
        ->and($addresses['issueTrackers'])->toBe(['gitlab' => ['baseUrl'], 'github' => ['baseUrl']])
        ->and($addresses['exporters'])->toBe(['zabbix' => ['pushHost', 'pushPort']]);
});
