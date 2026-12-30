<?php

declare(strict_types=1);

namespace App\Modules\Account\Oidc;

use RuntimeException;

final class OidcException extends RuntimeException
{
    public const string FAILED = 'oidc_failed';

    public const string UNVERIFIED_EMAIL = 'oidc_unverified_email';

    public const string UNVERIFIED_ACCOUNT = 'oidc_unverified_account';

    public const string UNKNOWN_MEMBER = 'oidc_unknown_member';

    public function __construct(string $reason, public readonly string $publicCode = self::FAILED)
    {
        parent::__construct($reason);
    }
}
