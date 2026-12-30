<?php

declare(strict_types=1);

namespace App\Modules\Account\Directory;

use App\Core\Enums\AccountSource;
use App\Core\Enums\MemberRole;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Account\Actions\ProvenAddress;
use App\Modules\System\Audit\AuditLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Connects people of the directory with accounts. Only the id of the directory connects them, never an equal address,
 * so nobody takes over an account that exists for a different reason.
 */
final readonly class DirectoryAccounts
{
    public function __construct(private Directory $directory, private DirectorySettings $settings, private ProvenAddress $address) {}

    /**
     * The account of a person whose password the directory just accepted.
     *
     * @throws ValidationException
     * @throws DirectoryException
     */
    public function enter(DirectoryPerson $person): User
    {
        $user = $this->accountOf($person);

        if ($user !== null) {
            $this->refresh($user, $person);

            return $user;
        }

        if (! $this->settings->createsAccounts) {
            throw $this->refused(__('You have no access here yet. Ask an owner of a workspace to add you.'));
        }

        $role = $this->directory->roleOf($person);

        if ($role === null) {
            throw $this->refused(__('You are in no group that may enter. Ask an administrator.'));
        }

        $workspace = Workspace::query()->withoutDemo()->find($this->settings->workspaceId);

        if ($workspace === null) {
            throw $this->refused(__('There is no workspace for new people yet. Ask an administrator.'));
        }

        return $this->createAt($workspace, $person, $role);
    }

    /**
     * Finds or creates the account. It runs inside a transaction, where a second request for the same person waits.
     *
     * @throws ValidationException
     */
    public function open(DirectoryPerson $person, string $locale, string $field = 'email'): User
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["directory:{$person->id}"]);
        $user = $this->accountOf($person);

        if ($user !== null) {
            $this->refresh($user, $person);

            return $user;
        }

        if ($person->email === null) {
            throw $this->refused(__('This person has no email address in the directory.'), $field);
        }

        if (User::query()->where('email', $person->email)->exists()) {
            throw $this->takenAddress($field);
        }

        $user = new User(['name' => $person->name, 'email' => $person->email, 'password' => Str::random(64), 'locale' => $locale]);
        $user->forceFill([
            'email_verified_at' => now(),
            'source' => AccountSource::Directory,
            'directory_id' => $person->id,
            'username' => $person->username,
            'directory_synced_at' => now(),
        ])->save();
        AuditLog::record('account.created', $user, ['source' => [null, AccountSource::Directory], 'email' => [null, $user->email]]);

        return $user;
    }

    /**
     * Hands an existing account over to the directory. Whoever calls it has the right to do so.
     *
     * @throws ValidationException
     */
    public function adopt(User $user, DirectoryPerson $person): void
    {
        $holder = $this->accountOf($person);

        if ($holder !== null && ! $holder->is($user)) {
            throw $this->refused(__('This person of the directory already has an account.'), 'username');
        }

        $user->forceFill([
            'source' => AccountSource::Directory,
            'directory_id' => $person->id,
            'password' => Str::random(64),
            'pending_email' => null,
        ]);
        $this->fill($user, $person);
        $this->address->record($user);
    }

    /**
     * Takes over what the directory says. An address that belongs to another account stays as it is.
     */
    public function refresh(User $user, DirectoryPerson $person): void
    {
        $before = $user->only(['name', 'email', 'username']);
        $this->fill($user, $person);
        $user->save();
        $changes = [];

        foreach ($before as $field => $value) {
            if ($user->getAttribute($field) !== $value) {
                $changes[$field] = [$value, $user->getAttribute($field)];
            }
        }

        if ($changes !== []) {
            AuditLog::record('account.changed', $user, $changes);
        }
    }

    private function fill(User $user, DirectoryPerson $person): void
    {
        $isFree = $person->email !== null
            && User::query()->where('email', $person->email)->whereKeyNot($user->id)->doesntExist();

        $user->forceFill([
            'name' => $person->name,
            'username' => $person->username,
            'email' => $isFree ? $person->email : $user->email,
            'email_verified_at' => $isFree && $person->email !== $user->email ? now() : $user->email_verified_at,
            'directory_synced_at' => now(),
            'directory_disabled_at' => $person->isDisabled ? $user->directory_disabled_at ?? now() : null,
        ]);
    }

    private function createAt(Workspace $workspace, DirectoryPerson $person, MemberRole $role): User
    {
        try {
            return DB::transaction(function () use ($workspace, $person, $role): User {
                $user = $this->open($person, $workspace->locale);

                if ($user->wasRecentlyCreated) {
                    $membership = $workspace->memberships()->create(['user_id' => $user->id, 'role' => $role]);
                    AuditLog::record('member.added', $membership->setRelation('user', $user), ['role' => [null, $role]], $workspace);
                }

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->takenAddress('email');
        }
    }

    private function accountOf(DirectoryPerson $person): ?User
    {
        return User::query()->where('source', AccountSource::Directory)->where('directory_id', $person->id)->first();
    }

    private function takenAddress(string $field): ValidationException
    {
        return $this->refused(__('An account with this address exists already. An owner can switch it to the directory on the page of the person.'), $field);
    }

    private function refused(string $message, string $field = 'email'): ValidationException
    {
        return ValidationException::withMessages([$field => $message]);
    }
}
