<?php

declare(strict_types=1);

namespace App\Modules\Account\SignIn;

use App\Core\Enums\AccountSource;
use App\Models\User;
use App\Modules\Account\Directory\Directory;
use App\Modules\Account\Directory\DirectoryAccounts;
use App\Modules\Account\Directory\DirectoryException;
use App\Modules\Account\Directory\DirectorySettings;
use App\Modules\Account\Support\PasswordPolicy;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Finds the account behind a login and a password. An account of this server always wins over the directory, so a
 * person of the directory never reaches it through an equal address.
 */
final readonly class SignIn
{
    private const string REQUEST_KEY = 'monitor.signed-in';

    private const int DIRECTORY_PAUSE_SECONDS = 10;

    public function __construct(
        private Directory $directory,
        private DirectorySettings $settings,
        private DirectoryAccounts $accounts,
        private Repository $cache,
    ) {}

    /**
     * The sign in runs in two steps that both ask for the account, and only the first one checks the password.
     */
    public function handle(Request $request): ?User
    {
        $known = $request->attributes->get(self::REQUEST_KEY);

        if ($known instanceof User) {
            return $known;
        }

        $user = $this->attempt((string) $request->string('email'), (string) $request->input('password'));
        $request->attributes->set(self::REQUEST_KEY, $user);

        if ($user?->source === AccountSource::Directory && ! $this->settings->syncsHourly) {
            $request->merge(['remember' => false]);
        }

        return $user;
    }

    public function confirm(User $user, #[SensitiveParameter] ?string $password): bool
    {
        if ($password === null || $password === '') {
            return false;
        }

        if ($user->source === AccountSource::Directory) {
            return $this->directory->isEnabled()
                && $this->askDirectory(fn (): bool => $this->directory->verify((string) $user->directory_id, $password), 'password');
        }

        return $user->hasLocalPassword() && Hash::check($password, $user->password);
    }

    private function attempt(string $login, #[SensitiveParameter] string $password): ?User
    {
        $user = User::query()->where('email', mb_strtolower($login))->first();

        if ($user !== null && $user->source !== AccountSource::Directory) {
            return $this->attemptLocally($user, $password);
        }

        if (! $this->directory->isEnabled()) {
            return null;
        }

        $person = $this->askDirectory(fn () => $this->directory->signIn($login, $password), 'email');

        return $person === null ? null : $this->askDirectory(fn (): User => $this->accounts->enter($person), 'email');
    }

    private function attemptLocally(User $user, #[SensitiveParameter] string $password): ?User
    {
        if (! $user->hasLocalPassword() || ! Hash::check($password, $user->password)) {
            $this->failLikeTheDirectory();

            return null;
        }

        if (! PasswordPolicy::allows($user)) {
            throw ValidationException::withMessages(['email' => __('Passwords of this server are turned off. Choose a different way to sign in.')]);
        }

        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => $password])->save();
        }

        return $user;
    }

    /**
     * While the directory is down, a wrong password answers alike for all accounts. Otherwise the answer would tell
     * which address belongs to this server.
     */
    private function failLikeTheDirectory(): void
    {
        if ($this->directory->isEnabled() && $this->cache->has($this->pauseKey())) {
            throw $this->unavailable('email');
        }
    }

    /**
     * After a failure the directory is left alone for a moment, so waiting sign ins do not use up the server.
     *
     * @template T
     *
     * @param  callable(): T  $question
     * @return T
     */
    private function askDirectory(callable $question, string $field): mixed
    {
        if ($this->cache->has($this->pauseKey())) {
            throw $this->unavailable($field);
        }

        try {
            return $question();
        } catch (DirectoryException $exception) {
            $this->cache->put($this->pauseKey(), true, self::DIRECTORY_PAUSE_SECONDS);
            Log::warning('The directory could not be asked', ['reason' => $exception->getMessage(), 'cause' => $exception->getPrevious()?->getMessage()]);

            throw $this->unavailable($field);
        }
    }

    private function unavailable(string $field): ValidationException
    {
        return ValidationException::withMessages([
            $field => __('The directory does not answer, so its people cannot sign in at the moment. An address with a password of this server still works.'),
        ]);
    }

    private function pauseKey(): string
    {
        return 'directory:paused:'.$this->settings->fingerprint();
    }
}
