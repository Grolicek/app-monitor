<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Account\Directory\DirectoryConnector;
use App\Modules\Account\Directory\DirectorySettings;
use LdapRecord\Connection;
use LdapRecord\Testing\ConnectionFake;

/** A company directory in memory behind the fake connection of the library. */
final class FakeDirectory implements DirectoryConnector
{
    private const string SERVICE = 'cn=service,dc=example,dc=com';

    public bool $isDown = false;

    public int $opened = 0;

    /** @var list<array<string, mixed>> */
    public array $entries = [];

    /** @var array<string, string> */
    public array $passwords = [self::SERVICE => 'service-password'];

    /** @var list<string> */
    public array $binds = [];

    /** @var list<string> */
    public array $filters = [];

    /** @param  array<string, mixed>  $settings */
    public static function install(array $settings = []): self
    {
        $directory = new self;
        app()->instance(DirectoryConnector::class, $directory);
        config(['monitor.directory' => [...self::settings(), ...$settings]]);

        return $directory;
    }

    /** @return array<string, mixed> */
    public static function settings(): array
    {
        return [
            'is_enabled' => true, 'label' => 'Company', 'hosts' => ['ldap.example.com'], 'port' => 636, 'encryption' => 'ldaps',
            'verifies_certificate' => true, 'ca_certificate' => null, 'base_dn' => 'dc=example,dc=com', 'bind_username' => self::SERVICE,
            'bind_password' => 'service-password', 'user_filter' => '(objectClass=person)', 'username_attribute' => 'uid', 'name_attribute' => 'cn',
            'email_attribute' => 'mail', 'id_attribute' => 'entryUUID', 'creates_accounts' => false, 'workspace_id' => null, 'group_roles' => [],
            'default_role' => null, 'syncs_hourly' => true,
        ];
    }

    /** @param  array<string, list<string>>  $changes */
    public function add(string $username, array $changes = [], string $password = 'directory-password'): self
    {
        $dn = "uid={$username},ou=people,dc=example,dc=com";
        $this->entries[] = [
            'dn' => $dn, 'objectclass' => ['person'], 'uid' => [$username], 'cn' => [ucfirst($username).' Directory'],
            'mail' => ["{$username}@example.com"], 'entryuuid' => ["id-{$username}"], ...$changes,
        ];
        $this->passwords[$dn] = $password;

        return $this;
    }

    /** @param  list<string>  $members */
    public function addGroup(string $dn, array $members): self
    {
        $this->entries[] = [
            'dn' => $dn, 'objectclass' => ['groupOfNames'], 'cn' => ['Group'],
            'member' => array_map(fn (string $username): string => "uid={$username},ou=people,dc=example,dc=com", $members),
        ];

        return $this;
    }

    /** @param  array<string, list<string>>  $changes */
    public function change(string $username, array $changes): void
    {
        foreach ($this->entries as $position => $entry) {
            if (($entry['uid'] ?? null) === [$username]) {
                $this->entries[$position] = [...$entry, ...$changes];
            }
        }
    }

    public function remove(string $username): void
    {
        $this->entries = array_values(array_filter($this->entries, fn (array $entry): bool => ($entry['uid'] ?? null) !== [$username]));
    }

    public function open(DirectorySettings $settings): Connection
    {
        $settings->assertUsable();
        $this->opened++;

        return new ConnectionFake([
            'hosts' => $settings->hosts, 'port' => $settings->port, 'base_dn' => $settings->baseDn,
            'username' => $settings->bindUsername, 'password' => $settings->bindPassword,
        ], new FakeLdap($this));
    }
}
