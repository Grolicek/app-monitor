<?php

declare(strict_types=1);

namespace App\Modules\Mail\Graph;

use OpenSSLAsymmetricKey;

/**
 * Signs for PS256 as RFC 8017 describes it. RFC 7518 wants a salt as long as the hash, and openssl_sign cannot
 * promise that length on every version of PHP.
 */
final class PssSignature
{
    private const int HASH_BYTES = 32;

    private const string TRAILER = "\xbc";

    public static function create(string $data, OpenSSLAsymmetricKey $key): string
    {
        $details = openssl_pkey_get_details($key);

        if ($details === false) {
            throw GraphFailure::certificateUnreadable();
        }

        $keyBits = (int) $details['bits'];
        $block = str_pad(self::encode($data, $keyBits - 1), intdiv($keyBits + 7, 8), "\0", STR_PAD_LEFT);
        $signature = '';

        if (! openssl_private_encrypt($block, $signature, $key, OPENSSL_NO_PADDING)) {
            throw GraphFailure::certificateUnreadable();
        }

        return $signature;
    }

    private static function encode(string $data, int $bits): string
    {
        $length = intdiv($bits + 7, 8);
        $salt = random_bytes(self::HASH_BYTES);
        $hash = hash('sha256', str_repeat("\0", 8).hash('sha256', $data, true).$salt, true);
        $paddingLength = $length - 2 * self::HASH_BYTES - 2;

        if ($paddingLength < 0) {
            throw GraphFailure::certificateUnreadable();
        }

        $block = str_repeat("\0", $paddingLength)."\x01".$salt;
        $masked = $block ^ self::mask($hash, strlen($block));
        $unusedBits = 8 * $length - $bits;
        $masked[0] = chr(ord($masked[0]) & (0xFF >> $unusedBits));

        return $masked.$hash.self::TRAILER;
    }

    private static function mask(string $seed, int $length): string
    {
        $mask = '';

        for ($counter = 0; strlen($mask) < $length; $counter++) {
            $mask .= hash('sha256', $seed.pack('N', $counter), true);
        }

        return substr($mask, 0, $length);
    }
}
