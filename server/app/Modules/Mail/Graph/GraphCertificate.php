<?php

declare(strict_types=1);

namespace App\Modules\Mail\Graph;

use Carbon\CarbonImmutable;
use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use SensitiveParameter;

/** Reads PEM and PFX, either from a file or from a value in base64. */
final readonly class GraphCertificate
{
    private const string PEM_MARK = '-----BEGIN';

    private function __construct(
        private OpenSSLCertificate $certificate,
        private OpenSSLAsymmetricKey $key,
        public CarbonImmutable $validFrom,
        public CarbonImmutable $expiresAt,
    ) {}

    /**
     * @throws GraphFailure
     */
    public static function load(GraphSettings $settings): self
    {
        [$certificate, $key] = self::material($settings);
        $certificate = @openssl_x509_read($certificate);
        $key = @openssl_pkey_get_private($key, $settings->certificatePassphrase);

        if ($certificate === false || $key === false || ! openssl_x509_check_private_key($certificate, $key)) {
            throw GraphFailure::certificateUnreadable();
        }

        $facts = openssl_x509_parse($certificate);

        if ($facts === false || (openssl_pkey_get_details($key)['type'] ?? null) !== OPENSSL_KEYTYPE_RSA) {
            throw GraphFailure::certificateUnreadable();
        }

        return new self(
            $certificate,
            $key,
            CarbonImmutable::createFromTimestampUTC($facts['validFrom_time_t']),
            CarbonImmutable::createFromTimestampUTC($facts['validTo_time_t']),
        );
    }

    /**
     * @throws GraphFailure
     */
    public function ensureValid(): void
    {
        $now = CarbonImmutable::now();

        if ($now->greaterThanOrEqualTo($this->expiresAt)) {
            throw GraphFailure::certificateExpired();
        }

        if ($now->lessThan($this->validFrom)) {
            throw GraphFailure::certificateNotYetValid();
        }
    }

    public function thumbprint(): string
    {
        return (string) openssl_x509_fingerprint($this->certificate, 'sha256', true);
    }

    public function sign(string $data): string
    {
        return PssSignature::create($data, $this->key);
    }

    /**
     * @return array{string, string}
     */
    private static function material(GraphSettings $settings): array
    {
        $certificate = self::read($settings->certificate);

        if (! str_contains($certificate, self::PEM_MARK)) {
            return self::fromPfx($certificate, $settings->certificatePassphrase);
        }

        return [$certificate, $settings->certificateKey === '' ? $certificate : self::read($settings->certificateKey)];
    }

    /**
     * @return array{string, string}
     */
    private static function fromPfx(string $content, #[SensitiveParameter] string $passphrase): array
    {
        $parts = [];

        if (! @openssl_pkcs12_read($content, $parts, $passphrase) || ! isset($parts['cert'], $parts['pkey'])) {
            throw GraphFailure::certificateUnreadable();
        }

        return [$parts['cert'], $parts['pkey']];
    }

    private static function read(#[SensitiveParameter] string $value): string
    {
        if (str_contains($value, self::PEM_MARK)) {
            return $value;
        }

        $content = @is_file($value)
            ? @file_get_contents($value)
            : base64_decode((string) preg_replace('/\s+/', '', $value), true);

        if ($content === false || $content === '') {
            throw GraphFailure::certificateUnreadable();
        }

        return $content;
    }
}
