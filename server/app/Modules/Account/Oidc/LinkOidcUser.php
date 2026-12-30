<?php

declare(strict_types=1);

namespace App\Modules\Account\Oidc;

use App\Core\Enums\AccountSource;
use App\Models\User;
use App\Modules\Account\Actions\ProvenAddress;
use Laravel\Socialite\Two\User as OidcUser;

final readonly class LinkOidcUser
{
    public function __construct(private OidcSettings $settings, private ProvenAddress $address) {}

    /**
     * Find the member this identity belongs to and link both on the first sign in. An account whose address nobody
     * confirmed may belong to a different person, so it is linked only when no password ever opens it.
     */
    public function handle(OidcUser $identity): User
    {
        $subject = (string) $identity->getId();
        $user = User::query()
            ->where('oidc_issuer', $this->settings->issuer)
            ->where('oidc_subject', $subject)
            ->first() ?? $this->findByVerifiedEmail($identity);

        if ($user === null || $user->isDisabledByDirectory() || (! $user->is_administrator && $user->memberships()->doesntExist())) {
            throw new OidcException('No member matches the identity', OidcException::UNKNOWN_MEMBER);
        }

        $user->forceFill([
            'oidc_issuer' => $this->settings->issuer,
            'oidc_subject' => $subject,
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

        if ($user === null || $belongsToAnotherIdentity) {
            return null;
        }

        if ($user->isPending() || ($user->source === AccountSource::Sso && $user->email_verified_at === null)) {
            $this->address->record($user);
        } elseif ($user->email_verified_at === null) {
            throw new OidcException('The address of the account is not confirmed', OidcException::UNVERIFIED_ACCOUNT);
        }

        return $user;
    }
}
