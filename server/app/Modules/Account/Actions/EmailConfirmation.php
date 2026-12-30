<?php

declare(strict_types=1);

namespace App\Modules\Account\Actions;

use App\Models\User;
use App\Modules\Account\Notifications\ConfirmEmailNotification;
use App\Modules\Account\Notifications\EmailChangedNotification;
use App\Modules\Account\Notifications\EmailChangeRequestedNotification;
use App\Modules\Account\Support\MailDelivery;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification as Notifications;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** A new address counts only after its owner opened a signed link. The present one stays active until then. */
final readonly class EmailConfirmation
{
    private const int MAILS_PER_HOUR = 6;

    private const int SECONDS_PER_HOUR = 3600;

    public function __construct(private AccountLinks $links) {}

    public function requestChange(User $user, string $address): void
    {
        $this->ensureMayMail($user);
        $user->forceFill(['pending_email' => $address])->save();
        $this->mail($user, $address, new ConfirmEmailNotification($this->links->confirmation($user, $address)));
        $this->mail($user, $user->email, new EmailChangeRequestedNotification($address));
    }

    public function sendAgain(User $user): void
    {
        $address = $user->pending_email ?? ($user->email_verified_at === null ? $user->email : null);
        abort_if($address === null, 410);
        $this->ensureMayMail($user);
        $this->mail($user, $address, new ConfirmEmailNotification($this->links->confirmation($user, $address)));
    }

    public function cancelChange(User $user): void
    {
        $user->forceFill(['pending_email' => null])->save();
    }

    /**
     * The mark of the link fits one account and one address, so a replaced link and a foreign one are refused alike.
     */
    public function confirm(User $user, string $mark): void
    {
        if ($user->pending_email !== null && hash_equals(AccountLinks::markOf($user, $user->pending_email), $mark)) {
            $this->change($user, $user->pending_email);

            return;
        }

        $isPresentAddress = hash_equals(AccountLinks::markOf($user, $user->email), $mark);
        abort_unless($isPresentAddress && $user->email_verified_at === null, 410);
        $user->forceFill(['email_verified_at' => now()])->save();
    }

    private function change(User $user, string $address): void
    {
        $previousAddress = $user->email;

        try {
            DB::transaction(function () use ($user, $address): void {
                Password::deleteToken($user);
                $user->forceFill(['email' => $address, 'email_verified_at' => now(), 'pending_email' => null])->save();
            });
        } catch (UniqueConstraintViolationException) {
            $user->refresh();
            $this->cancelChange($user);

            throw ValidationException::withMessages(['email' => __('This address belongs to another account.')]);
        }

        $this->mail($user, $previousAddress, new EmailChangedNotification($address));
    }

    private function ensureMayMail(User $user): void
    {
        if (! MailDelivery::isConfigured()) {
            throw ValidationException::withMessages(['email' => __('The address can be changed after mail is set up on the server.')]);
        }

        abort_unless(RateLimiter::attempt("email-confirmation:{$user->id}", self::MAILS_PER_HOUR, fn (): bool => true, self::SECONDS_PER_HOUR), 429);
    }

    private function mail(User $user, string $address, Notification $notification): void
    {
        Notifications::route('mail', $address)->notify($notification->locale($user->locale));
    }
}
