<?php

declare(strict_types=1);

namespace App\Modules\Account\SignIn;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Session\Session;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;

/**
 * Ties the question for the second factor to the account as it was at the first one. A block, a new password or a new
 * source in between makes the person start again.
 */
final readonly class ChallengeProof
{
    private const string SESSION_KEY = 'login.proof';

    public function __construct(private Session $session) {}

    public function remember(TwoFactorAuthenticationChallenged $event): void
    {
        $this->session->put(self::SESSION_KEY, $this->proofOf($event->user));
    }

    public function check(ValidTwoFactorAuthenticationCodeProvided $event): void
    {
        $proof = (string) $this->session->pull(self::SESSION_KEY);

        if (! hash_equals($this->proofOf($event->user), $proof)) {
            throw ValidationException::withMessages(['code' => __('Your account was changed in the meantime. Sign in again.')]);
        }
    }

    private function proofOf(Authenticatable $user): string
    {
        /** @var User $user */
        return hash_hmac('sha256', implode('|', [
            $user->id, $user->password, $user->source->value, $user->directory_id, $user->directory_disabled_at?->getTimestamp(),
        ]), (string) config('app.key'));
    }
}
