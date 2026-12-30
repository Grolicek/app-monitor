<?php

declare(strict_types=1);

namespace App\Modules\Account\Oidc;

use App\Models\User;
use Laravel\Socialite\Two\User as OidcUser;

final readonly class LinkOidcUser
{
    public function __construct(private OidcSettings $settings) {}

    /**
     * Find the member this identity belongs to and link both on the first sign in.
     */
    public function handle(OidcUser $identity): User
    {
        $subject = (string) $identity->getId();
        $user = User::query()
            ->where('oidc_issuer', $this->settings->issuer)
            ->where('oidc_subject', $subject)
            ->first() ?? $this->findByVerifiedEmail($identity);

        if ($user === null || $user->memberships()->doesntExist()) {
            throw new OidcException('No member matches the identity', OidcException::UNKNOWN_MEMBER);
        }

        $user->forceFill([
            'oidc_issuer' => $this->settings->issuer,
            'oidc_subject' => $subject,
            'invited_at' => null,
        ])->save();

        return $user;
    }

    private function findByVerifiedEmail(OidcUser $identity): ?User
    {
        $isVerified = in_array($identity->getRaw()['email_verified'] ?? false, [true, 'true'], true);

        if (! $isVerified || ! is_string($identity->getEmail()) || $identity->getEmail() === '') {
            throw new OidcException('The identity has no verified email', OidcException::UNVERIFIED_EMAIL);
        }

        $user = User::query()->where('email', mb_strtolower($identity->getEmail()))->first();
        $belongsToAnotherIdentity = $user?->oidc_issuer === $this->settings->issuer;

        return $belongsToAnotherIdentity ? null : $user;
    }
}
