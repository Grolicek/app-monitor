<?php

declare(strict_types=1);

namespace Tests\Support;

use LdapRecord\LdapRecordException;
use LdapRecord\LdapResultResponse;
use LdapRecord\Testing\LdapFake;
use LogicException;
use SensitiveParameter;

/** Answers like a real server: it evaluates every filter and accepts a sign in without a password. */
final class FakeLdap extends LdapFake
{
    public function __construct(private readonly FakeDirectory $directory) {}

    public function bind(?string $dn = null, #[SensitiveParameter] ?string $password = null, ?array $controls = null): LdapResultResponse
    {
        $this->ensureUp();
        $this->directory->binds[] = (string) $dn;
        $isAccepted = (string) $password === '' || ($this->directory->passwords[$dn] ?? null) === $password;
        $response = new LdapResultResponse($isAccepted ? 0 : 49);
        $this->handleBindResponse($response);
        $this->shouldReturnErrorNumber($response->errorCode)->shouldReturnError($isAccepted ? 'Success' : 'Invalid credentials');

        return $response;
    }

    public function search(string $dn, string $filter, array $attributes, bool $onlyAttributes = false, int $size = 0, int $time = 0, int $deref = LDAP_DEREF_NEVER, ?array $controls = null): mixed
    {
        $this->ensureUp();
        $this->directory->filters[] = $filter;
        $entries = array_values(array_filter(
            $this->directory->entries,
            fn (array $entry): bool => str_ends_with($entry['dn'], $dn) && $this->matches($entry, $filter),
        ));

        return $this->entries($size === 0 ? $entries : array_slice($entries, 0, $size));
    }

    public function read(string $dn, string $filter, array $attributes, bool $onlyAttributes = false, int $size = 0, int $time = 0, int $deref = LDAP_DEREF_NEVER, ?array $controls = null): mixed
    {
        $this->ensureUp();
        $group = array_filter($this->directory->entries, fn (array $entry): bool => $entry['dn'] === $dn && $this->matches($entry, $filter));

        return $this->entries(array_values($group));
    }

    private function ensureUp(): void
    {
        if ($this->directory->isDown) {
            throw new LdapRecordException("Can't contact LDAP server", -1);
        }
    }

    /** @param  list<array<string, mixed>>  $entries */
    private function entries(array $entries): array
    {
        return ['count' => count($entries), ...array_map(function (array $entry): array {
            foreach ($entry as $name => $values) {
                $entry[$name] = is_array($values) ? ['count' => count($values), ...$values] : $values;
            }

            return $entry;
        }, $entries)];
    }

    /** @param  array<string, mixed>  $entry */
    private function matches(array $entry, string $filter): bool
    {
        $rest = $filter;
        $isMatch = $this->evaluate($entry, $rest);

        if ($rest !== '') {
            throw new LogicException("The filter {$filter} has text after its end");
        }

        return $isMatch;
    }

    /** @param  array<string, mixed>  $entry */
    private function evaluate(array $entry, string &$rest): bool
    {
        if (preg_match('/^\(([&|])/', $rest, $group) === 1) {
            $rest = substr($rest, 2);
            $results = [];

            while (str_starts_with($rest, '(')) {
                $results[] = $this->evaluate($entry, $rest);
            }

            $this->expectEnd($rest);

            return $group[1] === '&' ? ! in_array(false, $results, true) : in_array(true, $results, true);
        }

        if (preg_match('/^\(([A-Za-z0-9.;:-]+)=([^()]*)/', $rest, $condition) !== 1) {
            throw new LogicException("The filter is not valid at {$rest}");
        }

        $rest = substr($rest, strlen($condition[0]));
        $this->expectEnd($rest);
        $pattern = implode('.*', array_map(
            fn (string $part): string => preg_quote((string) preg_replace_callback('/\\\\([0-9a-f]{2})/i', fn (array $code): string => (string) hex2bin($code[1]), $part), '/'),
            explode('*', $condition[2]),
        ));

        return preg_grep("/^{$pattern}$/isD", (array) ($entry[strtolower($condition[1])] ?? [])) !== [];
    }

    private function expectEnd(string &$rest): void
    {
        if (! str_starts_with($rest, ')')) {
            throw new LogicException("The filter is not closed at {$rest}");
        }

        $rest = substr($rest, 1);
    }
}
