<?php

declare(strict_types=1);

namespace App\Modules\Export\Zabbix;

use App\Core\Http\SafeSocketAddress;
use RuntimeException;

final readonly class ZabbixSender
{
    private const int TIMEOUT_SECONDS = 5;

    public function __construct(private SafeSocketAddress $addresses) {}

    /**
     * Send one value to a trapper item or throw when Zabbix does not accept it.
     */
    public function send(string $receiver, int $port, string $hostName, string $itemKey, string $value): void
    {
        $connection = @stream_socket_client(
            'tcp://'.$this->addresses->resolve($receiver, $port),
            timeout: self::TIMEOUT_SECONDS,
        );

        if ($connection === false) {
            throw new RuntimeException('The Zabbix receiver could not be reached.');
        }

        stream_set_timeout($connection, self::TIMEOUT_SECONDS);

        try {
            $this->write($connection, SenderPacket::encode(json_encode([
                'request' => 'sender data',
                'data' => [['host' => $hostName, 'key' => $itemKey, 'value' => $value]],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));

            $answer = $this->read($connection, SenderPacket::answerLength($this->read($connection, SenderPacket::HEADER_BYTES)));
        } finally {
            fclose($connection);
        }

        $this->assertAccepted($answer);
    }

    /**
     * @param  resource  $connection
     */
    private function write($connection, string $bytes): void
    {
        while ($bytes !== '') {
            $written = @fwrite($connection, $bytes);

            if ($written === false || $written === 0) {
                throw new RuntimeException('The connection to the Zabbix receiver ended early.');
            }

            $bytes = substr($bytes, $written);
        }
    }

    /**
     * @param  resource  $connection
     */
    private function read($connection, int $length): string
    {
        $bytes = '';

        while (strlen($bytes) < $length) {
            $part = fread($connection, $length - strlen($bytes));

            if ($part === false || $part === '') {
                throw new RuntimeException('The Zabbix receiver did not answer in time.');
            }

            $bytes .= $part;
        }

        return $bytes;
    }

    private function assertAccepted(string $answer): void
    {
        $decoded = json_decode($answer, true);
        $info = is_array($decoded) ? (string) ($decoded['info'] ?? '') : '';
        $isProcessed = preg_match('/\bprocessed: 1\b/', $info) === 1;

        if (! $isProcessed || ($decoded['response'] ?? null) !== 'success') {
            throw new RuntimeException('Zabbix did not accept the summary. Check the host name, the template and the allowed senders.');
        }
    }
}
