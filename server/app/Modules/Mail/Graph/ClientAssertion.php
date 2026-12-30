<?php

declare(strict_types=1);

namespace App\Modules\Mail\Graph;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final class ClientAssertion
{
    public const string TYPE = 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer';

    private const int VALID_SECONDS = 300;

    public static function create(GraphSettings $settings): string
    {
        $certificate = GraphCertificate::load($settings);
        $certificate->ensureValid();
        $now = CarbonImmutable::now()->getTimestamp();

        $content = self::encodeJson([
            'alg' => 'PS256',
            'typ' => 'JWT',
            'x5t#S256' => self::encode($certificate->thumbprint()),
        ]).'.'.self::encodeJson([
            'aud' => $settings->tokenUrl(),
            'iss' => $settings->clientId,
            'sub' => $settings->clientId,
            'jti' => (string) Str::uuid(),
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + self::VALID_SECONDS,
        ]);

        return $content.'.'.self::encode($certificate->sign($content));
    }

    /**
     * @param  array<string, string|int>  $values
     */
    private static function encodeJson(array $values): string
    {
        return self::encode(json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
