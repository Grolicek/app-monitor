<?php

declare(strict_types=1);

namespace App\Core\Http;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\IpUtils;

final readonly class SafeAddress
{
    private const array ALWAYS_BLOCKED = [
        '0.0.0.0/8',
        '169.254.0.0/16',
        '100.100.100.200/32',
        '168.63.129.16/32',
        '192.0.0.0/24',
        '224.0.0.0/4',
        '240.0.0.0/4',
        '::/128',
        'fe80::/10',
        'fd00:ec2::/32',
        'fd20:ce::/32',
        'ff00::/8',
    ];

    private const array PRIVATE_NETWORKS = [
        '10.0.0.0/8',
        '100.64.0.0/10',
        '127.0.0.0/8',
        '172.16.0.0/12',
        '192.168.0.0/16',
        '198.18.0.0/15',
        '::1/128',
        'fc00::/7',
        'fec0::/10',
    ];

    private const array EMBEDDED_IPV4 = [
        '::/96' => 12,
        '::ffff:0:0/96' => 12,
        '64:ff9b::/96' => 12,
        '2002::/16' => 2,
    ];

    public function __construct(private HostResolver $resolver, private Factory $http) {}

    /**
     * Throw when a request to this address could reach a forbidden network.
     *
     * @throws InvalidArgumentException
     */
    public function assertAllowed(string $url): void
    {
        $this->target($url);
    }

    /**
     * A client bound to the verified address of this URL, so a later DNS answer cannot redirect it.
     * It follows no redirects and is meant for requests to the same host only.
     *
     * @throws InvalidArgumentException
     */
    public function client(string $url): PendingRequest
    {
        $target = $this->target($url);
        $addresses = implode(',', array_map($this->bracketed(...), $target['addresses']));
        $isNamed = filter_var($target['host'], FILTER_VALIDATE_IP) === false;
        $binding = $isNamed ? [CURLOPT_RESOLVE => ["{$target['host']}:{$target['port']}:{$addresses}"]] : [];

        return $this->http
            ->timeout(10)
            ->connectTimeout(5)
            ->withOptions([
                'allow_redirects' => false,
                'proxy' => '',
                'curl' => $binding,
            ]);
    }

    /**
     * The verified addresses of a host for a connection that is no web request.
     *
     * @return non-empty-list<string>
     *
     * @throws InvalidArgumentException
     */
    public function addressesOf(string $host): array
    {
        $addresses = $this->addresses(strtolower(trim($host, '[]')));

        foreach ($addresses as $address) {
            $this->assertAddressAllowed($address);
        }

        return $addresses;
    }

    /**
     * @return array{host: string, port: int, addresses: non-empty-list<string>}
     */
    private function target(string $url): array
    {
        $parts = parse_url($url);

        if (! is_array($parts) || preg_match('/[\s\\\\[:cntrl:]]/', $url) === 1) {
            throw new InvalidArgumentException(__('The address is not a valid URL.'));
        }

        $scheme = strtolower($parts['scheme'] ?? '');

        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException(__('The address must start with http or https.'));
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException(__('The address must not contain a user name or a password.'));
        }

        $host = strtolower(trim($parts['host'] ?? '', '[]'));
        $addresses = $this->addresses($host);

        foreach ($addresses as $address) {
            $this->assertAddressAllowed($address);
        }

        return [
            'host' => $host,
            'port' => $parts['port'] ?? ($scheme === 'https' ? 443 : 80),
            'addresses' => $addresses,
        ];
    }

    /**
     * @return non-empty-list<string>
     */
    private function addresses(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        $isPlainName = preg_match('/^[a-z0-9_-]+(\.[a-z0-9_-]+)*$/', $host) === 1;
        $isUnusualNumber = preg_match('/(^|\.)(0x[0-9a-f]*|[0-9]+)$/', $host) === 1;

        if (! $isPlainName || $isUnusualNumber) {
            throw new InvalidArgumentException(__('The address has no valid host name.'));
        }

        $addresses = $this->resolver->resolve($host);

        if ($addresses === []) {
            throw new InvalidArgumentException(__('The host name of the address cannot be resolved.'));
        }

        return $addresses;
    }

    private function assertAddressAllowed(string $address): void
    {
        $candidates = array_filter([$address, $this->embeddedIpv4($address)]);

        foreach ($candidates as $candidate) {
            if (IpUtils::checkIp($candidate, self::ALWAYS_BLOCKED)) {
                throw new InvalidArgumentException(__('The address leads to a network that is never allowed.'));
            }

            $isPrivate = IpUtils::checkIp($candidate, self::PRIVATE_NETWORKS);

            if ($isPrivate && ! config('monitor.network.allow_private')) {
                throw new InvalidArgumentException(__('The address leads to a private network.'));
            }
        }
    }

    private function embeddedIpv4(string $address): ?string
    {
        if (! str_contains($address, ':') || IpUtils::checkIp($address, ['::/127'])) {
            return null;
        }

        foreach (self::EMBEDDED_IPV4 as $network => $offset) {
            if (IpUtils::checkIp($address, $network)) {
                return inet_ntop(substr((string) inet_pton($address), $offset, 4)) ?: null;
            }
        }

        return null;
    }

    private function bracketed(string $address): string
    {
        return str_contains($address, ':') ? "[{$address}]" : $address;
    }
}
