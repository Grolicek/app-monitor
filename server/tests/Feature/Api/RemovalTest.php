<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Event;
use App\Models\Problem;
use App\Models\Project;
use App\Modules\Checks\Jobs\RunCheck;
use App\Modules\Ingest\Removal\DeleteRemovedData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Api\Office;

beforeEach(function () {
    Queue::fake();
    $this->office = Office::open();
    $this->actingAs($this->office->user);
    $this->token = $this->postJson($this->office->url("environments/{$this->office->environment->id}/token"))->json('data.token');
    $this->send = fn () => $this->postJson('/api/v1/ingest/heartbeat', ['service' => 'Worker'], ['Authorization' => "Bearer {$this->token}"]);
    ($this->send)()->assertAccepted();
    Event::query()->create([
        'environment_id' => $this->office->environment->id, 'type' => 'request', 'group_hash' => 'a', 'name' => 'a', 'occurred_at' => now(),
    ]);
    $this->problem = Problem::factory()->for($this->office->environment)->create();
    $this->run = fn () => app()->call([new DeleteRemovedData, 'handle']);
});

it('hides an environment at once and deletes its data in a job', function () {
    $id = $this->office->environment->id;
    $this->deleteJson($this->office->url("environments/{$id}"))->assertNoContent();

    Queue::assertPushedTimes(DeleteRemovedData::class, 1);
    expect(Event::query()->count())->toBe(1);
    $this->getJson($this->office->url("environments/{$id}"))->assertNotFound();
    $this->getJson($this->office->url("problems/{$this->problem->id}"))->assertNotFound();
    $this->getJson($this->office->url('overview'))->assertJsonPath('data.environments', [])->assertJsonPath('data.counts.warning', 0);
    $this->getJson($this->office->url('problems'))->assertJsonPath('data', [])->assertJsonPath('meta.counts.unresolved', 0);
    $this->getJson($this->office->url('projects'))->assertJsonPath('data.0.environments', []);
    ($this->send)()->assertUnauthorized();

    ($this->run)();

    expect(Environment::withTrashed()->count() + Event::query()->count() + Problem::query()->count())->toBe(0)
        ->and(Project::query()->count())->toBe(1);
});

it('hides a project at once and frees its name', function () {
    $project = $this->office->project;
    $this->deleteJson($this->office->url("projects/{$project->slug}"))->assertNoContent();

    $this->getJson($this->office->url("projects/{$project->slug}"))->assertNotFound();
    $this->getJson($this->office->url('projects'))->assertJsonPath('data', []);
    $this->getJson($this->office->url('overview'))->assertJsonPath('data.counts.environments', 0);
    ($this->send)()->assertUnauthorized();
    $this->postJson($this->office->url('projects'), ['name' => 'Office shop', 'platform' => 'laravel'])->assertCreated()->assertJsonPath('data.slug', 'office-shop');

    ($this->run)();

    expect(Project::withTrashed()->pluck('slug')->all())->toBe(['office-shop'])
        ->and(Environment::withTrashed()->count() + Event::query()->count())->toBe(0);
});

it('continues in another turn when the time of one is over', function () {
    $this->deleteJson($this->office->url("environments/{$this->office->environment->id}"))->assertNoContent();
    $job = (new DeleteRemovedData)->withFakeQueueInteractions();

    $job->handle(secondsPerTurn: 0);

    $job->assertReleased();
    expect(Event::query()->count())->toBe(1);
});

it('leaves nothing for the evaluation, the checks and the export', function () {
    $check = $this->office->environment->checks()->create(['type' => 'http', 'name' => 'Home', 'config' => ['url' => 'https://example.com']]);
    $this->deleteJson($this->office->url("environments/{$this->office->environment->id}"))->assertNoContent();

    $this->artisan('checks:run')->assertSuccessful();
    $this->artisan('problems:evaluate')->assertSuccessful();
    app()->call([new RunCheck($check->id), 'handle']);

    Queue::assertNotPushed(RunCheck::class);
    expect(DB::table('evaluation_states')->count())->toBe(0)->and($check->fresh()->last_run_at)->toBeNull();
});

it('finds a removal again whose job was lost', function () {
    $this->office->environment->delete();
    $this->artisan('monitor:prune')->assertSuccessful();

    Queue::assertPushed(DeleteRemovedData::class);
});
