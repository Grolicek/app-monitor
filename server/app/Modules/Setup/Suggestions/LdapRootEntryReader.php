<?php

declare(strict_types=1);

namespace App\Modules\Setup\Suggestions;

use App\Core\Http\SafeAddress;
use InvalidArgumentException;
use LDAP\Connection;
use LDAP\Result;

/**
 * Reads the root entry, which every directory shows to everybody. No name and no password leaves this server.
 */
final readonly class LdapRootEntryReader implements RootEntryReader
{
    private const int PORT = 389;

    private const int TIMEOUT_SECONDS = 2;

    public function __construct(private SafeAddress $addresses) {}

    public function read(string $host): ?RootEntry
    {
        try {
            $address = $this->addresses->addressesOf($host)[0];
        } catch (InvalidArgumentException) {
            return null;
        }

        $target = str_contains($address, ':') ? "[{$address}]" : $address;
        $connection = @ldap_connect("ldap://{$target}:".self::PORT);

        return $connection === false ? null : $this->ask($connection);
    }

    private function ask(Connection $connection): ?RootEntry
    {
        ldap_set_option($connection, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($connection, LDAP_OPT_REFERRALS, 0);
        ldap_set_option($connection, LDAP_OPT_NETWORK_TIMEOUT, self::TIMEOUT_SECONDS);
        ldap_set_option($connection, LDAP_OPT_TIMEOUT, self::TIMEOUT_SECONDS);

        $result = @ldap_read($connection, '', '(objectClass=*)', ['defaultNamingContext', 'namingContexts'], 0, 1, self::TIMEOUT_SECONDS);
        $entries = $result instanceof Result ? ldap_get_entries($connection, $result) : false;
        @ldap_unbind($connection);
        $entry = is_array($entries) && is_array($entries[0] ?? null) ? $entries[0] : [];

        return RootEntry::from($this->values($entry, 'defaultnamingcontext')[0] ?? null, $this->values($entry, 'namingcontexts'));
    }

    /**
     * @param  array<array-key, mixed>  $entry
     * @return list<string>
     */
    private function values(array $entry, string $attribute): array
    {
        $values = is_array($entry[$attribute] ?? null) ? $entry[$attribute] : [];
        unset($values['count']);

        return array_values(array_filter($values, is_string(...)));
    }
}
