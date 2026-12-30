<?php

declare(strict_types=1);

namespace App\Modules\Account\Actions;

use App\Core\Enums\AccountSource;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Account\Directory\Directory;
use App\Modules\Account\Directory\DirectoryAccounts;
use App\Modules\Account\Directory\DirectoryPerson;
use App\Modules\Account\Notifications\EmailChangedNotification;
use App\Modules\Account\Sessions\AccountSessions;
use App\Modules\Account\Support\AccountRights;
use App\Modules\Account\Support\MailDelivery;
use App\Modules\System\Administrators;
use App\Modules\System\Audit\AuditLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Changes the account of a person on behalf of somebody who is in charge of it. */
final readonly class AccountManager
{
    private const array AUDITED = ['name', 'email', 'source', 'username'];

    public function __construct(
        private AccountRights $rights,
        private Administrators $administrators,
        private Directory $directory,
        private DirectoryAccounts $directoryAccounts,
        private AccountSessions $sessions,
        private PasswordLink $links,
    ) {}

    /**
     * @param  array{name?: string, email?: string, source?: string, username?: string|null, isAdministrator?: bool}  $input
     * @return array{isMailed: bool, url: string|null}
     */
    public function change(Membership $membership, array $input, User $actor, ?string $currentSessionId): array
    {
        $user = $membership->user;
        $source = AccountSource::from($input['source'] ?? $user->source->value);
        $username = mb_strtolower(trim((string) ($input['username'] ?? $user->username)));
        $isMoving = $source !== $user->source || ($source === AccountSource::Directory && $username !== $user->username);
        $values = $source === AccountSource::Directory && $isMoving ? [] : $this->newValues($user, $input);
        $isAdministrator = $input['isAdministrator'] ?? $user->is_administrator;

        abort_if($isAdministrator !== $user->is_administrator && ! $actor->is_administrator, 403);
        abort_if($isMoving && ! $this->rights->mayChangeSource($actor, $membership) && ! $this->rights->mayManage($actor, $membership), 403);
        abort_if($values !== [] && ! $this->rights->mayManage($actor, $membership), 403);
        $this->ensureValuesFit($source, $values);

        $person = $isMoving ? $this->findPerson($user, $source, $username) : null;

        try {
            DB::transaction(function () use ($user, $membership, $source, $values, $isMoving, $person, $isAdministrator, $actor, $currentSessionId): void {
                $this->administrators->lock();
                $this->lock($user);
                $before = $user->only(self::AUDITED);
                $this->applyValues($user, $values);

                if ($isMoving && $source !== AccountSource::Local) {
                    $this->administrators->ensureLocalOneRemainsWithout($user, 'source');
                }

                if ($isMoving) {
                    $this->move($user, $source, $person);
                    $this->sessions->endAll($user, exceptId: $user->is($actor) ? $currentSessionId : null);
                }

                $this->record($membership, $before);
                $this->changeAdministrator($user, $isAdministrator);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('This address belongs to another account.')]);
        }

        $membership->refresh();

        return $isMoving && $source === AccountSource::Local && ! $user->isPending()
            ? $this->links->send($user)
            : ['isMailed' => false, 'url' => null];
    }

    /** @return array{isMailed: bool, url: string|null} */
    public function sendPasswordLink(Membership $membership, User $actor): array
    {
        $this->ensureManages($membership, $actor);
        $link = $this->links->send($membership->user);
        AuditLog::record('account.password_link_sent', $membership, workspace: $membership->workspace);

        return $link;
    }

    public function removeTwoFactor(Membership $membership, User $actor): void
    {
        $this->ensureManages($membership, $actor);
        $membership->user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
        AuditLog::record('account.two_factor_removed', $membership, workspace: $membership->workspace);
    }

    /**
     * Ends one place where the person is signed in, or all of them.
     */
    public function endSessions(Membership $membership, User $actor, ?string $session = null): void
    {
        $this->ensureManages($membership, $actor);

        if ($session === null) {
            $this->sessions->endAll($membership->user);
        } else {
            abort_unless($this->sessions->end($membership->user, $session), 404);
        }

        AuditLog::record('account.sessions_ended', $membership, workspace: $membership->workspace);
    }

    private function ensureManages(Membership $membership, User $actor): void
    {
        abort_unless($this->rights->mayManage($actor, $membership), 403);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{name?: string, email?: string}
     */
    private function newValues(User $user, array $input): array
    {
        $values = [];

        if (isset($input['name']) && $input['name'] !== $user->name) {
            $values['name'] = $input['name'];
        }

        if (isset($input['email']) && mb_strtolower($input['email']) !== $user->email) {
            $values['email'] = mb_strtolower($input['email']);
        }

        return $values;
    }

    /** @param  array{name?: string, email?: string}  $values */
    private function ensureValuesFit(AccountSource $source, array $values): void
    {
        if ($source === AccountSource::Directory && $values !== []) {
            throw ValidationException::withMessages([(string) array_key_first($values) => __('This is changed where the account comes from.')]);
        }
    }

    private function findPerson(User $user, AccountSource $source, string $username): ?DirectoryPerson
    {
        if (! $this->rights->isOpen($source, $user)) {
            throw ValidationException::withMessages(['source' => __('This way of signing in is not set up on the server.')]);
        }

        if ($source !== AccountSource::Directory) {
            return null;
        }

        return $this->directory->expect($username);
    }

    private function lock(User $user): void
    {
        $current = User::query()->lockForUpdate()->findOrFail($user->id);
        $user->setRawAttributes($current->getAttributes(), sync: true);
    }

    /** @param  array{name?: string, email?: string}  $values */
    private function applyValues(User $user, array $values): void
    {
        $user->forceFill($values);

        if (! isset($values['email'])) {
            $user->save();

            return;
        }

        if (User::query()->where('email', $values['email'])->whereKeyNot($user->id)->exists()) {
            throw ValidationException::withMessages(['email' => __('This address belongs to another account.')]);
        }

        $previousAddress = (string) $user->getOriginal('email');
        DB::table('password_reset_tokens')->where('email', $previousAddress)->delete();
        $user->forceFill(['email_verified_at' => null, 'pending_email' => null])->save();

        if (MailDelivery::isConfigured() && ! $user->isPending()) {
            DB::afterCommit(fn () => Notification::route('mail', $previousAddress)
                ->notify((new EmailChangedNotification($values['email']))->locale($user->locale)));
        }
    }

    /**
     * The password of the source before stops working at once, because a random one takes its place.
     */
    private function move(User $user, AccountSource $source, ?DirectoryPerson $person): void
    {
        Password::deleteToken($user);

        if ($person !== null) {
            $this->directoryAccounts->adopt($user, $person);

            return;
        }

        $user->forceFill([
            'source' => $source,
            'password' => Str::random(64),
            'pending_email' => null,
            'directory_id' => null,
            'username' => null,
            'directory_synced_at' => null,
            'directory_disabled_at' => null,
        ])->save();
    }

    private function changeAdministrator(User $user, bool $isAdministrator): void
    {
        if ($isAdministrator === $user->is_administrator) {
            return;
        }

        if (! $isAdministrator) {
            $this->administrators->revoke($user);

            return;
        }

        if ($user->isPending()) {
            throw ValidationException::withMessages(['isAdministrator' => __('This person has not accepted the invitation yet. Send the invitation again.')]);
        }

        $this->administrators->grant($user);
    }

    /** @param  array<string, mixed>  $before */
    private function record(Membership $membership, array $before): void
    {
        $changes = [];

        foreach ($before as $field => $value) {
            if ($membership->user->getAttribute($field) !== $value) {
                $changes[$field] = [$value, $membership->user->getAttribute($field)];
            }
        }

        if ($changes !== []) {
            AuditLog::record('account.changed', $membership, $changes, $membership->workspace);
        }
    }
}
