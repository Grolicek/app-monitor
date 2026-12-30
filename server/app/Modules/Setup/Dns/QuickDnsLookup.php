<?php

declare(strict_types=1);

namespace App\Modules\Setup\Dns;

/**
 * Asks the name servers of the host and gives up after a second, because the resolver of PHP has no time limit. A
 * system without the file of name servers uses the resolver of PHP.
 */
final readonly class QuickDnsLookup implements DnsLookup
{
    private const string QUESTION_NAME = '/^(?=.{1,253}$)[a-z0-9_-]{1,63}(\.[a-z0-9_-]{1,63})+$/iD';

    private const int TIMEOUT_SECONDS = 1;

    private const int MOST_SERVERS = 2;

    private const int LARGEST_PACKET_BYTES = 4096;

    public function __construct(private string $settingsFile = '/etc/resolv.conf') {}

    public function ask(string $name, DnsType $type): array
    {
        if (preg_match(self::QUESTION_NAME, $name) !== 1) {
            return [];
        }

        $servers = $this->servers();
        $records = $servers === [] ? $this->askSystem($name, $type) : $this->askServers($servers, $name, $type);

        usort($records, fn (DnsRecord $one, DnsRecord $other): int => [$one->priority, -$one->weight] <=> [$other->priority, -$other->weight]);

        return $records;
    }

    /**
     * @param  non-empty-list<string>  $servers
     * @return list<DnsRecord>
     */
    private function askServers(array $servers, string $name, DnsType $type): array
    {
        foreach ($servers as $server) {
            $records = $this->askServer($server, $name, $type);

            if ($records !== null) {
                return $records;
            }
        }

        return [];
    }

    /** @return list<DnsRecord>|null */
    private function askServer(string $server, string $name, DnsType $type): ?array
    {
        $address = str_contains($server, ':') ? "[{$server}]" : $server;
        $socket = @stream_socket_client("udp://{$address}:53", timeout: self::TIMEOUT_SECONDS);

        if ($socket === false) {
            return null;
        }

        $id = random_int(0, 0xFFFF);
        stream_set_timeout($socket, self::TIMEOUT_SECONDS);
        $isSent = @fwrite($socket, DnsMessage::question($id, $name, $type)) !== false;
        $answer = $isSent ? @fread($socket, self::LARGEST_PACKET_BYTES) : false;
        fclose($socket);

        return is_string($answer) && $answer !== '' ? DnsMessage::answer($answer, $id, $name, $type) : null;
    }

    /** @return list<string> */
    private function servers(): array
    {
        $settings = is_readable($this->settingsFile) ? (string) file_get_contents($this->settingsFile) : '';
        preg_match_all('/^\s*nameserver\s+([0-9a-f:.]+)/mi', $settings, $matches);

        return array_slice(array_values(array_filter(
            $matches[1],
            fn (string $server): bool => filter_var($server, FILTER_VALIDATE_IP) !== false,
        )), 0, self::MOST_SERVERS);
    }

    /** @return list<DnsRecord> */
    private function askSystem(string $name, DnsType $type): array
    {
        $rows = @dns_get_record($name, match ($type) {
            DnsType::A => DNS_A,
            DnsType::Cname => DNS_CNAME,
            DnsType::Mx => DNS_MX,
            DnsType::Srv => DNS_SRV,
        }) ?: [];

        return array_values(array_filter(array_map(fn (array $row): ?DnsRecord => DnsRecord::to(
            (string) ($row['target'] ?? $row['ip'] ?? ''),
            (int) ($row['pri'] ?? 0),
            (int) ($row['weight'] ?? 0),
            (int) ($row['port'] ?? 0),
        ), $rows)));
    }
}
