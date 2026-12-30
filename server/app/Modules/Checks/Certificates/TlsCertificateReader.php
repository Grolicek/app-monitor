<?php

declare(strict_types=1);

namespace App\Modules\Checks\Certificates;

use App\Core\Http\SafeSocketAddress;
use App\Modules\Checks\CheckFailure;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

final readonly class TlsCertificateReader implements CertificateReader
{
    public function __construct(private SafeSocketAddress $addresses) {}

    /**
     * An expired or foreign certificate is read as well, because its date is what this check reports.
     */
    public function expiresAt(string $host, int $port, int $timeoutSeconds): CarbonImmutable
    {
        $context = stream_context_create(['ssl' => [
            'peer_name' => $host,
            'capture_peer_cert' => true,
            'verify_peer' => false,
            'verify_peer_name' => false,
        ]]);
        $connection = @stream_socket_client(
            "ssl://{$this->verifiedAddress($host, $port)}",
            timeout: $timeoutSeconds,
            context: $context,
        );

        if ($connection === false) {
            throw new CheckFailure(__('No secure connection could be opened.'));
        }

        $certificate = stream_context_get_params($connection)['options']['ssl']['peer_certificate'] ?? null;
        fclose($connection);
        $fields = $certificate === null ? false : openssl_x509_parse($certificate);

        if ($fields === false || ! isset($fields['validTo_time_t'])) {
            throw new CheckFailure(__('The server presented no readable certificate.'));
        }

        return CarbonImmutable::createFromTimestampUTC($fields['validTo_time_t']);
    }

    private function verifiedAddress(string $host, int $port): string
    {
        try {
            return $this->addresses->resolve($host, $port);
        } catch (InvalidArgumentException $exception) {
            throw new CheckFailure($exception->getMessage());
        }
    }
}
