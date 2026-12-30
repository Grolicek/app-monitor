<?php

declare(strict_types=1);

use App\Core\Enums\MemberRole;
use App\Models\User;
use App\Modules\Account\Sessions\Device;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\Office;

const FIREFOX = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:140.0) Gecko/20100101 Firefox/140.0';

function storeSession(User $user, string $id, int $minutesAgo = 1): void
{
    DB::table('sessions')->insert([
        'id' => $id, 'user_id' => $user->id, 'ip_address' => '192.0.2.7', 'user_agent' => FIREFOX, 'payload' => '', 'last_activity' => now()->subMinutes($minutesAgo)->getTimestamp(),
    ]);
}

beforeEach(function () {
    config(['session.driver' => 'database', 'session.lifetime' => 60]);
    $this->office = Office::open();
    $this->password = 'a-long-password';
    $this->office->user->forceFill(['password' => $this->password, 'email' => 'anna@example.com'])->save();
});

it('lists the own places and ends them without showing a real id', function () {
    $this->actingAs($this->office->user);
    storeSession($this->office->user, 'real-session-one');
    storeSession($this->office->user, 'real-session-two', 2);
    storeSession($this->office->user, 'expired', 61);
    storeSession($this->office->member(MemberRole::Member), 'of-somebody-else');

    $answer = $this->getJson('/api/v1/account/sessions')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.browser', 'Firefox')->assertJsonPath('data.0.system', 'Windows')->assertJsonPath('data.0.ip', '192.0.2.7')->assertJsonPath('data.0.isCurrent', false);
    expect($answer->getContent())->not->toContain('real-session')->not->toContain('of-somebody-else');

    $this->deleteJson('/api/v1/account/sessions/'.$answer->json('data.0.id'))->assertNoContent();
    expect(DB::table('sessions')->where('id', 'real-session-one')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'real-session-two')->exists())->toBeTrue();
    $this->deleteJson('/api/v1/account/sessions/'.$answer->json('data.0.id'))->assertNotFound();

    $this->deleteJson('/api/v1/account/sessions')->assertNoContent();
    expect(DB::table('sessions')->where('id', 'like', 'real-%')->count())->toBe(0)->and(DB::table('sessions')->where('id', 'of-somebody-else')->exists())->toBeTrue();
});

it('never ends the session of a different person', function () {
    $colleague = $this->office->member(MemberRole::Member);
    storeSession($colleague, 'session-of-colleague');
    $this->actingAs($this->office->user);
    $member = $this->office->membershipOf($colleague);
    $id = $this->getJson($this->office->url("members/{$member->id}"))->assertJsonCount(1, 'data.sessions')->json('data.sessions.0.id');

    $this->deleteJson("/api/v1/account/sessions/{$id}")->assertNotFound();
    $own = $this->office->membershipOf($this->office->member(MemberRole::Viewer));
    $this->deleteJson($this->office->url("members/{$own->id}/account/sessions/{$id}"))->assertNotFound();
    $this->deleteJson($this->office->url("members/{$member->id}/account/sessions/not-an-id"))->assertNotFound();
    $this->deleteJson($this->office->url("members/{$member->id}/account/sessions/{$id}"))->assertNoContent();
    expect(DB::table('sessions')->where('user_id', $colleague->id)->count())->toBe(0);
});

it('ends every place after a block, a removal and a new source', function (callable $act) {
    $colleague = $this->office->member(MemberRole::Member);
    $colleague->forceFill(['remember_token' => 'old', 'source' => 'sso'])->save();
    storeSession($colleague, 'session-of-colleague');
    $this->actingAs($this->office->user);

    $act($this, $this->office, $this->office->membershipOf($colleague)->id);
    expect(DB::table('sessions')->where('user_id', $colleague->id)->count())->toBe(0)->and($colleague->refresh()->remember_token)->not->toBe('old');
})->with([
    'block' => [fn ($test, Office $office, int $id) => $test->patchJson($office->url("members/{$id}"), ['isBlocked' => true])->assertOk()],
    'removal' => [fn ($test, Office $office, int $id) => $test->deleteJson($office->url("members/{$id}"))->assertNoContent()],
    'source' => [fn ($test, Office $office, int $id) => $test->patchJson($office->url("members/{$id}/account"), ['source' => 'local'])->assertOk()],
]);

it('keeps a person signed in who still has another workspace', function () {
    $colleague = $this->office->member(MemberRole::Member);
    Office::open('second')->workspace->memberships()->create(['user_id' => $colleague->id, 'role' => MemberRole::Viewer]);
    storeSession($colleague, 'session-of-colleague');
    $this->actingAs($this->office->user)->patchJson($this->office->url("members/{$this->office->membershipOf($colleague)->id}"), ['isBlocked' => true])->assertOk();

    expect(DB::table('sessions')->where('user_id', $colleague->id)->count())->toBe(1);
});

it('ends all other places with a new password', function () {
    storeSession($this->office->user, 'stolen');
    $this->postJson('/login', ['email' => 'anna@example.com', 'password' => $this->password])->assertOk();

    $this->putJson('/user/password', ['current_password' => $this->password, 'password' => 'another-password', 'password_confirmation' => 'another-password'])->assertOk();
    expect(DB::table('sessions')->where('id', 'stolen')->exists())->toBeFalse();
    $this->getJson('/api/v1/session')->assertJsonPath('user.email', 'anna@example.com');
});

it('signs out through the own current place', function () {
    $this->postJson('/login', ['email' => 'anna@example.com', 'password' => $this->password])->assertOk();
    $this->withCredentials()->withCookie((string) config('session.cookie'), DB::table('sessions')->where('user_id', $this->office->user->id)->value('id'));
    $sessions = $this->getJson('/api/v1/account/sessions')->json('data');
    expect(array_column($sessions, 'isCurrent'))->toContain(true);
    $current = $sessions[array_search(true, array_column($sessions, 'isCurrent'), true)]['id'];

    $this->deleteJson("/api/v1/account/sessions/{$current}")->assertNoContent();
    $this->assertGuest();
});

it('names common devices', function (string $agent, ?string $browser, ?string $system) {
    expect(Device::of($agent))->browser->toBe($browser)->system->toBe($system);
})->with([
    [FIREFOX, 'Firefox', 'Windows'],
    ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36 Edg/140.0.0.0', 'Edge', 'Windows'],
    ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1', 'Safari', 'iOS'],
    ['Mozilla/5.0 (Linux; Android 15) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Mobile Safari/537.36', 'Chrome', 'Android'],
    ['curl/8.0', null, null],
]);

it('keeps everything closed until the required second factor is on', function (string $rule, MemberRole $role, bool $isClosed) {
    config(['session.driver' => 'array', 'monitor.security.requires_two_factor' => $rule]);
    $user = $this->office->member($role)->refresh();
    $this->actingAs($user);

    $this->getJson('/api/v1/session')->assertOk()->assertJsonPath('user.mustEnableTwoFactor', $isClosed);
    $answer = $this->getJson($this->office->url('overview'))->assertStatus($isClosed ? 403 : 200);

    if ($isClosed) {
        $answer->assertExactJson(['message' => 'Turn on the second factor to continue.', 'code' => 'two_factor_required']);
        $user->forceFill(['is_administrator' => true])->save();
        $this->getJson('/api/v1/system/status')->assertForbidden()->assertJsonPath('code', 'two_factor_required');
        $user->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
        $this->getJson($this->office->url('overview'))->assertOk();
    }
})->with([
    ['nobody', MemberRole::Owner, false], ['owners', MemberRole::Owner, true], ['owners', MemberRole::Member, false], ['everyone', MemberRole::Viewer, true],
]);
