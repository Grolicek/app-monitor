<?php

declare(strict_types=1);

use App\Core\Enums\AccountSource;
use App\Core\Enums\MemberRole;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Account\Directory\DirectorySync;
use Tests\Feature\Api\Office;
use Tests\Support\FakeDirectory;

function officeAdministrator(Office $office, AccountSource $source = AccountSource::Local): Membership
{
    $user = $office->member(MemberRole::Owner);
    $user->forceFill([
        'is_administrator' => true,
        'source' => $source,
        ...($source === AccountSource::Directory ? ['directory_id' => 'id-boris', 'username' => 'boris'] : []),
    ])->save();

    return $office->membershipOf($user);
}

function stillEnters(User $user): bool
{
    $user->refresh();

    return $user->is_administrator && $user->source === AccountSource::Local && $user->activeMemberships()->exists();
}

beforeEach(function () {
    $this->office = Office::open();
    $this->office->user->forceFill(['is_administrator' => true])->save();
    $this->last = $this->office->membershipOf($this->office->user);
    $this->other = officeAdministrator($this->office, AccountSource::Directory);
    $this->actingAs($this->other->user);
    $this->directory = FakeDirectory::install()->add('anna')->add('boris');
    config(['services.oidc' => ['enabled' => true, 'issuer' => 'https://id.example.com', 'client_id' => 'a', 'client_secret' => 'b', 'label' => 'Company', 'scopes' => ['openid']]]);
    $this->account = $this->office->url("members/{$this->last->id}/account");
    $this->member = $this->office->url("members/{$this->last->id}");
});

it('keeps the last local administrator', function (string $method, string $target, array $body, string $field) {
    $this->json($method, $this->{$target}, $body)->assertUnprocessable()->assertJsonValidationErrorFor($field);

    expect(stillEnters($this->last->user))->toBeTrue();
})->with([
    'without the right' => ['PATCH', 'account', ['isAdministrator' => false], 'isAdministrator'],
    'in the directory' => ['PATCH', 'account', ['source' => 'directory', 'username' => 'anna'], 'source'],
    'with single sign on' => ['PATCH', 'account', ['source' => 'sso'], 'source'],
    'both at once' => ['PATCH', 'account', ['source' => 'sso', 'isAdministrator' => false], 'source'],
    'blocked' => ['PATCH', 'member', ['isBlocked' => true], 'role'],
    'removed' => ['DELETE', 'member', [], 'role'],
]);

it('keeps the last one in the terminal and in the own account', function () {
    $this->artisan('monitor:administrator', ['email' => $this->last->user->email, '--revoke' => true])->assertFailed();
    $this->actingAs($this->last->user)->patchJson($this->account, ['source' => 'sso'])->assertJsonValidationErrorFor('source');
    $this->patchJson($this->account, ['isAdministrator' => false])->assertJsonValidationErrorFor('isAdministrator');

    expect(stillEnters($this->last->user))->toBeTrue();
});

it('says in the detail of the person that nothing of this is possible', function () {
    $this->getJson($this->member)->assertJsonPath('data.isLastLocalAdministrator', true)
        ->assertJsonPath('data.can', ['manageAccount' => true, 'changeSource' => false, 'setAdministrator' => false, 'remove' => false]);

    officeAdministrator($this->office);
    $this->getJson($this->member)->assertJsonPath('data.isLastLocalAdministrator', false)
        ->assertJsonPath('data.can', ['manageAccount' => true, 'changeSource' => true, 'setAdministrator' => true, 'remove' => true]);
});

it('lets one go while a second one stays', function (string $method, string $target, array $body) {
    officeAdministrator($this->office);

    $this->json($method, $this->{$target}, $body)->assertSuccessful();
    expect(stillEnters($this->last->user))->toBeFalse();
})->with([
    'role' => ['PATCH', 'account', ['isAdministrator' => false]],
    'source' => ['PATCH', 'account', ['source' => 'sso']],
    'block' => ['PATCH', 'member', ['isBlocked' => true]],
    'removal' => ['DELETE', 'member', []],
]);

it('counts nobody who is invited, blocked or without the right', function (array $user, array $membership) {
    $second = officeAdministrator($this->office);
    $second->user->forceFill($user)->save();
    $second->forceFill($membership)->save();

    $this->patchJson($this->account, ['source' => 'sso'])->assertJsonValidationErrorFor('source');
})->with([
    'invited' => [['invited_at' => now()], []],
    'blocked' => [[], ['blocked_at' => now()]],
    'no administrator' => [['is_administrator' => false], []],
    'gone from the directory' => [['directory_disabled_at' => now()], []],
]);

it('blocks the last one in one of two workspaces only', function () {
    $second = Office::open('second');
    $elsewhere = $second->workspace->memberships()->create(['user_id' => $this->last->user_id, 'role' => MemberRole::Member]);
    $second->workspace->memberships()->create(['user_id' => $this->other->user_id, 'role' => MemberRole::Owner]);

    $this->patchJson($this->member, ['isBlocked' => true])->assertOk();
    $this->patchJson($second->url("members/{$elsewhere->id}"), ['isBlocked' => true])->assertJsonValidationErrorFor('role');
    $this->deleteJson($second->url("members/{$elsewhere->id}"))->assertJsonValidationErrorFor('role');
});

it('keeps the last one when the directory loses its people', function () {
    $this->directory->remove('boris');
    app(DirectorySync::class)->run();

    expect($this->other->user->refresh()->isDisabledByDirectory())->toBeTrue()->and(stillEnters($this->last->user))->toBeTrue();
});
