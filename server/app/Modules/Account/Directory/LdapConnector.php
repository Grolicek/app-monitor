<?php

declare(strict_types=1);

namespace App\Modules\Account\Directory;

use Illuminate\Support\Facades\File;
use LdapRecord\Connection;

final class LdapConnector implements DirectoryConnector
{
    private const int TIMEOUT_SECONDS = 4;

    private const array SYSTEM_AUTHORITIES = ['/etc/ssl/certs/ca-certificates.crt', '/etc/pki/tls/certs/ca-bundle.crt', '/etc/ssl/cert.pem'];

    public function open(DirectorySettings $settings): Connection
    {
        $settings->assertUsable();

        return new Connection([
            'hosts' => $settings->hosts,
            'port' => $settings->port,
            'base_dn' => $settings->baseDn,
            'username' => $settings->bindUsername,
            'password' => $settings->bindPassword,
            'use_tls' => $settings->encryption === DirectoryEncryption::Ldaps,
            'use_starttls' => $settings->encryption === DirectoryEncryption::StartTls,
            'timeout' => self::TIMEOUT_SECONDS,
            'options' => $this->options($settings),
        ]);
    }

    /** @return array<int, mixed> */
    private function options(DirectorySettings $settings): array
    {
        return [
            LDAP_OPT_TIMEOUT => self::TIMEOUT_SECONDS,
            LDAP_OPT_X_TLS_REQUIRE_CERT => $settings->verifiesCertificate ? LDAP_OPT_X_TLS_DEMAND : LDAP_OPT_X_TLS_NEVER,
            LDAP_OPT_X_TLS_PROTOCOL_MIN => LDAP_OPT_X_TLS_PROTOCOL_TLS1_2,
            LDAP_OPT_X_TLS_CACERTFILE => $this->authorities($settings),
        ];
    }

    /**
     * The library reads authorities from a file only. Its name follows the content, so a change never meets a stale file.
     */
    private function authorities(DirectorySettings $settings): string
    {
        if ($settings->caCertificate === '') {
            return array_find(self::SYSTEM_AUTHORITIES, fn (string $path): bool => is_readable($path))
                ?? openssl_get_cert_locations()['default_cert_file'];
        }

        $path = storage_path('framework/cache/directory-'.hash('sha256', $settings->caCertificate).'.pem');

        if (! File::exists($path) || File::get($path) !== $settings->caCertificate) {
            File::ensureDirectoryExists(dirname($path));
            File::replace($path, $settings->caCertificate, 0600);
        }

        return $path;
    }
}
