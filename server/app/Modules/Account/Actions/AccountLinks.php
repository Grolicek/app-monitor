<?php

declare(strict_types=1);

namespace App\Modules\Account\Actions;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\URL;

final class AccountLinks
{
    public const int INVITATION_DAYS = 7;

    public const int CONFIRMATION_HOURS = 24;

    /**
     * A mailed link carries a mark of its address, because opening it proves that the person reads that mailbox.
     */
    public function invitation(Membership $membership, bool $isMailed): string
    {
        $signedPath = URL::temporarySignedRoute('invitations.show', now()->addDays(self::INVITATION_DAYS), [
            'membership' => $membership->id,
            ...($isMailed ? ['mailed' => self::markOf($membership->user, $membership->user->email)] : []),
        ], absolute: false);

        return $this->page("/invitations/{$membership->id}", $signedPath);
    }

    public function confirmation(User $user, string $address): string
    {
        $signedPath = URL::temporarySignedRoute('email-confirmation.confirm', now()->addHours(self::CONFIRMATION_HOURS), [
            'address' => self::markOf($user, $address),
        ], absolute: false);

        return $this->page('/confirm-email', $signedPath);
    }

    public static function markOf(User $user, string $address): string
    {
        return hash('sha256', "{$user->id}|{$address}");
    }

    private function page(string $path, string $signedPath): string
    {
        return rtrim((string) config('app.url'), '/').$path.'?'.parse_url($signedPath, PHP_URL_QUERY);
    }
}
