<?php

declare(strict_types=1);

namespace App\Modules\Live;

use SensitiveParameter;

/**
 * Derives the keys of the hub from one secret. The container reads this file without the framework.
 */
final readonly class LiveKeys
{
    private function __construct(
        #[SensitiveParameter] public string $publisher,
        #[SensitiveParameter] public string $subscriber,
    ) {}

    public static function from(#[SensitiveParameter] ?string $ownKey, #[SensitiveParameter] string $applicationKey): self
    {
        $secret = $ownKey === null || $ownKey === '' ? $applicationKey : $ownKey;

        return new self(
            hash_hmac('sha256', 'live signals, publisher', $secret),
            hash_hmac('sha256', 'live signals, subscriber', $secret),
        );
    }
}
