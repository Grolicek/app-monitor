<?php

declare(strict_types=1);

namespace Tests\Feature\Mail;

use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use RuntimeException;

final readonly class TestCertificate
{
    public const string PASSPHRASE = 'open-sesame-passphrase';

    private function __construct(
        public string $certificate,
        public string $key,
        public string $lockedKey,
        public string $pfx,
        public string $keyBody,
    ) {}

    public static function create(int $days = 365, int $bits = 2048): self
    {
        $settings = tempnam(sys_get_temp_dir(), 'ssl');
        file_put_contents($settings, "[req]\ndistinguished_name = name\n[name]\n");
        $options = ['config' => $settings, 'private_key_bits' => $bits, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256'];

        try {
            $key = openssl_pkey_new($options);
            $request = $key === false ? false : openssl_csr_new(['commonName' => 'monitor'], $key, $options);

            if (! $key instanceof OpenSSLAsymmetricKey || is_bool($request)) {
                throw new RuntimeException('The certificate of the test could not be made.');
            }

            $certificate = openssl_csr_sign($request, null, $key, $days, $options);

            if (! $certificate instanceof OpenSSLCertificate) {
                throw new RuntimeException('The certificate of the test could not be signed.');
            }

            openssl_x509_export($certificate, $certificatePem);
            openssl_pkey_export($key, $keyPem, null, $options);
            openssl_pkey_export($key, $lockedPem, self::PASSPHRASE, $options);
            openssl_pkcs12_export($certificate, $pfx, $key, self::PASSPHRASE);
        } finally {
            unlink($settings);
        }

        return new self($certificatePem, $keyPem, $lockedPem, $pfx, substr(explode("\n", $keyPem)[5], 0, 40));
    }
}
