<?php

declare(strict_types=1);

use App\Core\Enums\ChangedPart;
use App\Core\Events\EnvironmentChanged;
use App\Models\Environment;
use App\Models\Project;
use App\Modules\Live\Listeners;
use Tests\Feature\Api\Office;
use Tests\Feature\Live\RecordingHub;

beforeEach(function () {
    $this->office = Office::open();
    $this->second = Project::factory()->for($this->office->workspace)->create();
    $this->secondPlace = Environment::factory()->for($this->second)->create();
    $this->member = $this->office->limited([$this->office->project]);
    $this->hub = RecordingHub::install();
    $this->everyone = "workspaces/{$this->office->workspace->id}";
    $this->own = "members/{$this->member->id}";
    $this->heard = function (callable $change): array {
        $this->hub->openWindow();
        $change();

        return array_merge([], ...array_column($this->hub->signals, 'topics'));
    };
    $this->traffic = fn (Environment $environment) => fn () => event(new EnvironmentChanged($environment->id, ChangedPart::Traffic));
});

afterEach(fn () => $this->hub->remove());

it('gives a limited member an own topic', function () {
    $listeners = app(Listeners::class);

    expect($listeners->topicsFor($this->member->user))->toBe([$this->own])
        ->and($listeners->topicsFor($this->office->user))->toBe([$this->everyone]);

    $this->member->update(['blocked_at' => now()]);
    expect($listeners->topicsFor($this->member->user))->toBe([]);
});

it('tells a limited member only about own projects', function () {
    expect(($this->heard)(($this->traffic)($this->office->environment)))->toBe([$this->everyone, $this->own])
        ->and(($this->heard)(($this->traffic)($this->secondPlace)))->toBe([$this->everyone])
        ->and(($this->heard)(fn () => $this->second->update(['name' => 'Renamed'])))->toBe([$this->everyone])
        ->and(($this->heard)(fn () => $this->second->issueConnection()->create(['type' => 'gitlab', 'config' => []])))->toBe([$this->everyone])
        ->and(($this->heard)(fn () => Project::factory()->for($this->office->workspace)->create()))->toBe([$this->everyone])
        ->and(($this->heard)(fn () => $this->office->workspace->update(['name' => 'Renamed'])))->toBe([$this->everyone, $this->own]);
});

it('follows a change of a limited member at the next signal', function () {
    $this->member->projects()->sync([$this->second->id]);
    expect(($this->heard)(($this->traffic)($this->office->environment)))->toBe([$this->everyone])
        ->and(($this->heard)(($this->traffic)($this->secondPlace)))->toBe([$this->everyone, $this->own]);

    $this->member->update(['blocked_at' => now()]);
    expect(($this->heard)(($this->traffic)($this->secondPlace)))->toBe([$this->everyone]);
});
