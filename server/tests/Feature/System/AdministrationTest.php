<?php

declare(strict_types=1);

use App\Core\Enums\MemberRole;
use App\Models\AuditEntry;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\SelfCheck\SchedulerPulse;
use App\Modules\System\Audit\AuditLog;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\Office;

require_once __DIR__.'/helpers.php';

it('makes the person of the setup an administrator', function (): void {
    config(['monitor.setup.code' => str_repeat('setup-code-', 4)]);
    $this->postJson('/api/v1/setup/code', ['code' => str_repeat('setup-code-', 4)])->assertNoContent();
    $this->postJson('/api/v1/setup', ['workspaceName' => 'Office', 'name' => 'Ann', 'email' => 'ann@example.com', 'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1'])->assertNoContent();

    expect(User::query()->sole()->is_administrator)->toBeTrue();
});

it('gives the right to the oldest active owner of an existing installation', function (): void {
    $demo = Office::open('demo');
    $demo->workspace->update(['settings' => ['isDemo' => true]]);
    $office = Office::open();
    $younger = $office->member(MemberRole::Owner);
    $migration = require glob(database_path('migrations/*_update_users_table_add_is_administrator.php'))[0];
    $migration->down();
    $migration->up();

    expect(User::query()->where('is_administrator', true)->pluck('id')->all())->toBe([$office->user->id]);
});

it('gives and takes the right in the terminal and keeps the last one', function (): void {
    $first = administrator();
    $second = User::factory()->create(['email' => 'second@example.com']);
    $pending = User::factory()->create();
    $pending->forceFill(['invited_at' => now()])->save();

    $this->artisan('monitor:administrator', ['email' => $first->email, '--revoke' => true])->assertFailed();
    $this->artisan('monitor:administrator', ['email' => 'nobody@example.com'])->assertFailed();
    $this->artisan('monitor:administrator', ['email' => $pending->email])->assertFailed();
    $this->artisan('monitor:administrator', ['email' => 'Second@example.com'])->assertSuccessful();
    $this->artisan('monitor:administrator', ['email' => $first->email, '--revoke' => true])->assertSuccessful();

    expect($first->refresh()->is_administrator)->toBeFalse()->and($second->refresh()->is_administrator)->toBeTrue()
        ->and(AuditEntry::query()->count())->toBe(2);
});

it('lets a person of a broken directory in with a local password', function (): void {
    $user = User::factory()->create();
    $user->forceFill(['source' => 'directory', 'username' => 'ann', 'directory_id' => 'x', 'directory_disabled_at' => now()])->save();

    $this->artisan('monitor:administrator', ['email' => $user->email])->expectsOutputToContain('--local')->assertSuccessful();
    Artisan::call('monitor:administrator', ['email' => $user->email, '--local' => true]);
    preg_match('~/reset-password/([^?]+)\?~', Artisan::output(), $link);
    $this->postJson('/reset-password', ['token' => $link[1], 'email' => $user->email, 'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1'])->assertOk();
    $this->postJson('/login', ['email' => $user->email, 'password' => 'a-long-password-1'])->assertOk();

    $this->getJson('/api/v1/system/settings')->assertOk();
});

it('undoes wrong settings in the terminal', function (): void {
    $this->actingAs(administrator())->putJson('/api/v1/system/settings/directory', directorySettings())->assertOk();
    DB::table('system_settings')->insert(['section' => 'mail', 'values' => 'broken']);

    $this->artisan('monitor:settings', ['section' => 'directory'])->expectsOutputToContain('dc1.example.com')->doesntExpectOutputToContain('bind-secret-1')->assertSuccessful();
    $this->artisan('monitor:settings', ['section' => 'directory', '--reset' => true])->assertSuccessful();
    $this->artisan('monitor:settings', ['section' => 'mail', '--reset' => true])->assertSuccessful();
    $this->artisan('monitor:settings', ['section' => 'nothing', '--reset' => true])->assertFailed();

    expect(DB::table('system_settings')->count())->toBe(0)->and(config('monitor.directory.is_enabled'))->toBeFalse();
});

it('creates and joins workspaces', function (): void {
    $foreign = Office::open('foreign');
    $user = administrator();
    $this->actingAs($user);
    Membership::query()->create(['workspace_id' => $foreign->workspace->id, 'user_id' => $user->id, 'role' => MemberRole::Viewer, 'blocked_at' => now(), 'sees_all_projects' => false]);

    $created = $this->postJson('/api/v1/system/workspaces', ['name' => 'System', 'locale' => 'sk', 'timezone' => 'Europe/Bratislava'])
        ->assertCreated()->assertJsonPath('data.role', 'owner')->assertJsonPath('data.slug', 'system-2')->json('data.id');
    $listed = $this->getJson('/api/v1/system/workspaces')->assertOk()->assertJsonCount(3, 'data')->json('data');
    expect(collect($listed)->firstWhere('slug', 'foreign'))->toMatchArray(['role' => null, 'users' => 1, 'projects' => 1]);
    $this->postJson("/api/v1/system/workspaces/{$foreign->workspace->id}/join")->assertOk()->assertJsonPath('data.role', 'owner');
    $this->postJson("/api/v1/system/workspaces/{$foreign->workspace->id}/join")->assertOk();
    $this->getJson($foreign->url('settings'))->assertOk();
    $this->postJson('/api/v1/system/workspaces/999999/join')->assertNotFound();
    $this->postJson('/api/v1/system/workspaces', ['name' => ''])->assertUnprocessable();

    expect(AuditEntry::query()->orderBy('id')->pluck('action')->all())->toBe(['workspace.created', 'workspace.joined'])
        ->and(Workspace::query()->findOrFail($created)->timezone)->toBe('Europe/Bratislava');
});

it('reports on the server', function (): void {
    app(SchedulerPulse::class)->beat();
    $answer = $this->actingAs(administrator())->getJson('/api/v1/system/status')->assertOk();
    $checks = collect($answer->json('data.startedChecks'))->keyBy('key');

    expect($checks->keys()->all())->toBe(['database', 'queue', 'failedJobs', 'scheduler', 'live', 'mail', 'directory', 'storage', 'updates'])
        ->and($checks['database']['status'])->toBe('ok')->and($checks['scheduler']['status'])->toBe('ok')
        ->and($checks['mail']['status'])->toBe('unknown')->and($checks['directory']['status'])->toBe('unknown')
        ->and(array_column($answer->json('data.facts'), 'key'))->toBe(['phpVersion', 'databaseVersion', 'databaseBytes', 'events', 'users', 'workspaces', 'url']);

    DB::table('failed_jobs')->insert(['uuid' => 'a', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);
    $this->getJson('/api/v1/system/status')->assertJsonPath('data.startedChecks.2.status', 'warning')->assertJsonPath('data.startedChecks.2.value', '1');
});

it('shows owners the entries of their workspace only, page by page', function (): void {
    $office = Office::open();
    $member = $office->membershipOf($office->member(MemberRole::Member));
    $foreign = Office::open('foreign');
    $this->actingAs($office->user);

    foreach (range(1, 51) as $number) {
        AuditLog::record('workspace.updated', $office->workspace, ['name' => ['a', "b{$number}"]], $office->workspace);
    }

    AuditLog::record('member.updated', $member, ['role' => [MemberRole::Viewer, MemberRole::Member], 'password' => ['old', 'new']], $office->workspace);
    AuditLog::record('workspace.updated', $foreign->workspace, [], $foreign->workspace);

    $page = $this->getJson($office->url('audit'))->assertOk()->assertJsonCount(50, 'data')
        ->assertJsonPath('data.0.subject', ['type' => 'membership', 'id' => $member->id, 'name' => $member->user->name])
        ->assertJsonPath('data.0.actor.id', $office->user->id)
        ->assertJsonPath('data.0.changes.0.after', 'member')->assertJsonPath('data.0.changes.1.field', 'password')->assertJsonPath('data.0.changes.1.after', null);
    $this->getJson($office->url('audit?cursor='.$page->json('meta.nextCursor')))->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.nextCursor', null);
    $this->getJson($office->url("audit?member={$member->id}"))->assertOk()->assertJsonCount(1, 'data');
    $this->getJson($office->url('audit?member='.$foreign->membershipOf($foreign->user)->id))->assertNotFound();
    $this->actingAs($member->user)->getJson($office->url('audit'))->assertForbidden();
});

it('keeps the names of deleted records and forgets old entries', function (): void {
    $office = Office::open();
    $this->actingAs($office->user);
    AuditLog::record('workspace.updated', $office->workspace, [], $office->workspace);
    $name = $office->user->name;
    $office->user->delete();
    $entry = AuditEntry::query()->sole();
    expect($entry->actor_name)->toBe($name)->and($entry->actor_id)->toBeNull();

    $this->travel(401)->days();
    $this->artisan('monitor:prune-audit')->assertSuccessful();
    expect(AuditEntry::query()->count())->toBe(0);
});

it('records a change of the workspace', function (): void {
    $office = Office::open();
    $this->actingAs($office->user)->patchJson($office->url('settings'), ['name' => 'Renamed'])->assertOk();
    $this->patchJson($office->url('settings'), ['name' => 'Renamed'])->assertOk();

    expect(AuditEntry::query()->sole()->changes[0]['after'])->toBe('Renamed');
});
