<?php

declare(strict_types=1);

namespace App\Core\Http;

use InvalidArgumentException;

/** Verified addresses for connections that do not speak HTTP. */
final readonly class SafeSocketAddress
{
    public function __construct(private HostResolver $resolver, private SafeAddress $safeAddress) {}

    /**
     * The verified IP address and port to connect to, so a later DNS answer cannot redirect the connection.
     *
     * @throws InvalidArgumentException
     */
    public function resolve(string $host, int $port): string
    {
        $isAddress = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $address = $isAddress ? $host : ($this->resolver->resolve($host)[0] ?? null);

        if ($address === null) {
            throw new InvalidArgumentException(__('The host name of the address cannot be resolved.'));
        }

        $target = (str_contains($address, ':') ? "[{$address}]" : $address).":{$port}";
        $this->safeAddress->assertAllowed("https://{$target}");

        return $target;
    }
}
