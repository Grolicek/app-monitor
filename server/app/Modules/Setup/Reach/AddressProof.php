<?php

declare(strict_types=1);

namespace App\Modules\Setup\Reach;

/**
 * An answer that only this installation can give, so a different server behind an address is noticed.
 */
final class AddressProof
{
    public static function nonce(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function of(string $nonce): string
    {
        return hash_hmac('sha256', "address-proof:{$nonce}", (string) config('app.key'));
    }
}
