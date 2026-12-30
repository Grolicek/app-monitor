<?php

declare(strict_types=1);

namespace App\Modules\Setup\Dns;

/** One answer. The target is a host name in small letters, or an address for the type A. */
final readonly class DnsRecord
{
    private const string HOST_NAME = '/^(?=.{1,253}$)[a-z0-9_]([a-z0-9_-]{0,62})(\.[a-z0-9_-]{1,63})*$/D';

    private function __construct(public string $target, public int $priority, public int $weight, public int $port) {}

    /**
     * A name that is no host name, such as one with a space or a control character, gives no record.
     */
    public static function to(string $target, int $priority = 0, int $weight = 0, int $port = 0): ?self
    {
        $target = strtolower(rtrim($target, '.'));

        return preg_match(self::HOST_NAME, $target) === 1 ? new self($target, $priority, $weight, $port) : null;
    }
}
