<?php

declare(strict_types=1);

namespace App\Modules\Account\Directory;

use Carbon\CarbonImmutable;

/** Turns a raw entry of Active Directory, OpenLDAP or FreeIPA into a person. */
final readonly class EntryReader
{
    public const array STATE_ATTRIBUTES = ['memberof', 'useraccountcontrol', 'accountexpires', 'nsaccountlock', 'pwdaccountlockedtime'];

    private const array BINARY_ATTRIBUTES = ['objectguid', 'objectsid'];

    private const int ACCOUNT_DISABLED = 2;

    private const string LOCKED_BY_ADMINISTRATOR = '000001010000Z';

    private const int SECONDS_FROM_1601_TO_1970 = 11_644_473_600;

    private const int FILETIME_UNITS_PER_SECOND = 10_000_000;

    private const int LONGEST_TEXT = 255;

    public function __construct(private DirectorySettings $settings) {}

    /** @param  array<int|string, mixed>  $entry */
    public function read(array $entry): ?DirectoryPerson
    {
        $id = $this->first($entry, $this->settings->idAttribute);
        $username = $this->text($entry, $this->settings->usernameAttribute);
        $dn = $entry['dn'] ?? '';

        if ($id === null || $username === null || ! is_string($dn) || $dn === '') {
            return null;
        }

        $email = mb_strtolower((string) $this->text($entry, $this->settings->emailAttribute));

        return new DirectoryPerson(
            id: $this->isBinary() ? bin2hex($id) : $id,
            dn: $dn,
            username: mb_strtolower($username),
            name: $this->text($entry, $this->settings->nameAttribute) ?? $username,
            email: filter_var($email, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) === false ? null : $email,
            groups: $this->all($entry, 'memberof'),
            isDisabled: $this->isDisabled($entry),
        );
    }

    /**
     * The filter value of a stored id. Every byte of a binary id is written as its code.
     */
    public function idForFilter(string $id): string
    {
        if ($this->isBinary()) {
            return ctype_xdigit($id) ? '\\'.implode('\\', str_split($id, 2)) : ldap_escape($id, '', LDAP_ESCAPE_FILTER);
        }

        return ldap_escape($id, '', LDAP_ESCAPE_FILTER);
    }

    private function isBinary(): bool
    {
        return in_array($this->settings->idAttribute, self::BINARY_ATTRIBUTES, true);
    }

    /** @param  array<int|string, mixed>  $entry */
    private function isDisabled(array $entry): bool
    {
        $isSwitchedOff = ((int) $this->first($entry, 'useraccountcontrol') & self::ACCOUNT_DISABLED) !== 0
            || strtoupper((string) $this->first($entry, 'nsaccountlock')) === 'TRUE'
            || $this->first($entry, 'pwdaccountlockedtime') === self::LOCKED_BY_ADMINISTRATOR;

        return $isSwitchedOff || $this->isExpired((int) $this->first($entry, 'accountexpires'));
    }

    /**
     * Active Directory counts in units of 100 nanoseconds since 1601. Zero and the largest number mean never.
     */
    private function isExpired(int $expiry): bool
    {
        if ($expiry === 0 || $expiry === PHP_INT_MAX) {
            return false;
        }

        return intdiv($expiry, self::FILETIME_UNITS_PER_SECOND) - self::SECONDS_FROM_1601_TO_1970 <= CarbonImmutable::now()->getTimestamp();
    }

    /** @param  array<int|string, mixed>  $entry */
    private function text(array $entry, string $attribute): ?string
    {
        $text = trim(mb_scrub((string) $this->first($entry, $attribute)));

        return $text === '' ? null : mb_substr($text, 0, self::LONGEST_TEXT);
    }

    /** @param  array<int|string, mixed>  $entry */
    private function first(array $entry, string $attribute): ?string
    {
        return $this->all($entry, $attribute)[0] ?? null;
    }

    /**
     * @param  array<int|string, mixed>  $entry
     * @return list<string>
     */
    private function all(array $entry, string $attribute): array
    {
        $values = (array) ($entry[$attribute] ?? []);
        unset($values['count']);

        return array_values(array_filter($values, fn (mixed $value): bool => is_string($value) && $value !== ''));
    }
}
