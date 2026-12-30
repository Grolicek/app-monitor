<?php

declare(strict_types=1);

use App\Models\Check;
use App\Models\Environment;
use App\Models\Project;
use App\Modules\SelfCheck\SchedulerPulse;
use Illuminate\Console\Scheduling\Schedule;
use Tests\Feature\Api\Office;

beforeEach(function () {
    $this->travelTo('2026-05-05 10:30:00');
    $this->office = Office::open();
    $this->office->workspace->channels()->create(['type' => 'webhook', 'name' => 'Hook', 'config' => []]);
    $this->actingAs($this->office->user);
    $project = Project::factory()->for($this->office->workspace)->create();
    $this->check = Check::query()->create([
        'environment_id' => Environment::factory()->for($project)->create()->id, 'type' => 'http', 'name' => 'Page', 'interval_seconds' => 60, 'last_run_at' => now(),
    ]);
    $this->findingsAfter = function (int $seconds): array {
        $this->travel($seconds)->seconds();
        app(SchedulerPulse::class)->beat();

        return $this->getJson($this->office->url('health'))->assertOk()->json('data.findings');
    };
});

it('names an active check that does not run', function () {
    expect(($this->findingsAfter)(660))->toBe([])
        ->and(($this->findingsAfter)(1))->toBe([['key' => 'checks', 'since' => '2026-05-05T10:30:00Z']]);

    $this->check->update(['is_enabled' => false]);
    expect(($this->findingsAfter)(6000))->toBe([]);

    $this->check->update(['is_enabled' => true]);
    expect(($this->findingsAfter)(60))->toBe([]);
});

it('blames the scheduler alone when it stands still', function () {
    app(SchedulerPulse::class)->beat();
    $this->travel(1)->hours();

    expect($this->getJson($this->office->url('health'))->json('data.findings.*.key'))->toBe(['scheduler']);
});

it('frees the lock of a killed command before it is due twice more', function () {
    $longest = ['checks:run' => 2, 'exports:summarize' => 2, 'monitor:prune' => 55, 'issues:sync' => 10, 'monitor:directory-sync' => 55];
    $locked = collect(app(Schedule::class)->events())->filter(fn ($event) => $event->withoutOverlapping);

    expect($locked)->not->toBeEmpty();

    foreach ($locked as $event) {
        $command = collect(array_keys($longest))->first(fn (string $name): bool => str_contains((string) $event->command, $name));
        expect($command)->not->toBeNull()->and($event->expiresAt)->toBeLessThanOrEqual($longest[$command]);
    }
});
