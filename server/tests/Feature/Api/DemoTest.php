<?php

declare(strict_types=1);

use App\Console\Demo\DemoWorkspace;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Models\AuditEntry;
use App\Models\NotificationDelivery;
use App\Models\Problem;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\Office;

it('creates the demo and replaces only its own workspace', function () {
    $other = Office::open();

    $this->artisan('monitor:demo', ['--password' => 'demo-password'])->assertSuccessful();
    $this->artisan('monitor:demo', ['--password' => 'demo-password'])->assertSuccessful();

    expect(Workspace::query()->pluck('slug')->all())->toEqualCanonicalizing(['office', 'demo'])
        ->and($other->environment->fresh())->not->toBeNull()
        ->and(Problem::query()->distinct()->pluck('kind')->all())->toHaveCount(count(ProblemKind::cases()))
        ->and(Problem::query()->distinct()->pluck('state')->all())->toHaveCount(count(ProblemState::cases()));

    $states = fn (): array => Problem::query()->orderBy('id')->pluck('state', 'id')->all();
    $before = $states();
    $this->travel(3)->days();
    $this->artisan('problems:evaluate')->assertSuccessful();
    $this->travelBack();
    expect($states())->toBe($before)->and(NotificationDelivery::query()->count())->toBe(0);

    $this->postJson('/login', ['email' => DemoWorkspace::OWNER_EMAIL, 'password' => 'demo-password'])->assertOk();
    $overview = $this->getJson('/api/v1/workspaces/demo/overview')->assertOk()->json('data');

    expect($overview['environments'])->toHaveCount(8)
        ->and(array_values(array_unique(array_column($overview['environments'], 'status'))))->toEqualCanonicalizing(['critical', 'warning', 'silent', 'ok'])
        ->and(min($overview['environments'][0]['activity']))->toBeGreaterThan(0);

    $this->getJson('/api/v1/workspaces/demo/members')->assertJsonCount(6, 'data');

    $problem = Problem::query()->where('title', 'like', '%GatewayTimeout%')->sole();
    $detail = $this->getJson("/api/v1/workspaces/demo/problems/{$problem->id}")->assertOk()->json('data');
    expect(array_sum(array_column($detail['histogram'], 'count')))->toBe($detail['occurrences']);
    $this->getJson("/api/v1/workspaces/demo/problems/{$problem->id}/events")->assertJsonCount(40, 'data');
});

it('refuses production and foreign workspaces', function () {
    $this->app->detectEnvironment(fn () => 'production');
    $this->artisan('monitor:demo')->assertFailed();
    $this->app->detectEnvironment(fn () => 'testing');

    Office::open('demo');
    $this->artisan('monitor:demo')->assertFailed();
    expect(User::query()->where('email', DemoWorkspace::OWNER_EMAIL)->exists())->toBeFalse();
});

it('adds the missing people to an existing demo and leaves the rest alone', function () {
    $this->artisan('monitor:demo', ['--people' => true])->assertFailed();
    $demo = Office::open('demo');
    $this->artisan('monitor:demo', ['--people' => true])->assertFailed();
    $demo->workspace->update(['settings' => [Workspace::DEMO_MARK => true]]);
    $demo->project->update(['slug' => 'shop']);
    $list = fn (): array => $this->actingAs($demo->user)->getJson($demo->url('members'))->assertOk()->json('data');

    $this->artisan('monitor:demo', ['--people' => true])->assertSuccessful();
    $people = $list();
    expect($people)->toHaveCount(6)
        ->and(array_filter($people, fn (array $person): bool => $person['isBlocked']))->toHaveCount(1)
        ->and(array_filter($people, fn (array $person): bool => $person['isPending']))->toHaveCount(1)
        ->and(array_filter($people, fn (array $person): bool => $person['notifications']['isEnabled']))->toHaveCount(2)
        ->and(array_filter($people, fn (array $person): bool => $person['projectIds'] === [$demo->project->id]))->toHaveCount(1)
        ->and(array_column($people, 'role'))->toContain('viewer');

    User::query()->where('email', 'peter@example.com')->sole()->memberships()->delete();
    $this->artisan('monitor:demo', ['--people' => true])->assertSuccessful();
    expect($list())->toHaveCount(6)->and($demo->project->fresh())->not->toBeNull();
});

it('shows every source, places of sign in and a history of the demo', function () {
    $this->artisan('monitor:demo', ['--password' => 'demo-password'])->assertSuccessful();
    $this->artisan('monitor:demo', ['--password' => 'demo-password'])->assertSuccessful();
    $workspace = Workspace::query()->where('slug', 'demo')->sole();
    $sources = $workspace->memberships()->with('user')->get()->pluck('user.source.value')->countBy()->all();

    expect($sources)->toEqual(['local' => 2, 'directory' => 2, 'sso' => 2])
        ->and(DB::table('sessions')->count())->toBe(4)
        ->and(AuditEntry::query()->where('workspace_id', $workspace->id)->count())->toBe(7)
        ->and(User::query()->where('is_administrator', true)->sole()->email)->toBe(DemoWorkspace::OWNER_EMAIL);
});
