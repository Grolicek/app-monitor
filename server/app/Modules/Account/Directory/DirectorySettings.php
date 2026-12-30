<?php

declare(strict_types=1);

namespace App\Modules\Account\Directory;

use App\Core\Enums\MemberRole;
use Illuminate\Support\Str;
use SensitiveParameter;

final readonly class DirectorySettings
{
    private const string HOST = '/^(\[[0-9a-f:.]+\]|[a-z0-9]([a-z0-9._-]*[a-z0-9])?)$/iD';

    private const string ATTRIBUTE = '/^[a-z][a-z0-9.;-]*$/iD';

    private const array LOCAL_HOSTS = ['localhost', '127.0.0.1', '[::1]'];

    /**
     * @param  list<string>  $hosts
     * @param  list<array{group: string, role: MemberRole}>  $groupRoles
     */
    private function __construct(
        public bool $isEnabled,
        public string $label,
        public array $hosts,
        public int $port,
        public ?DirectoryEncryption $encryption,
        public bool $verifiesCertificate,
        public string $caCertificate,
        public string $baseDn,
        public string $bindUsername,
        #[SensitiveParameter] public string $bindPassword,
        public string $userFilter,
        public string $usernameAttribute,
        public string $nameAttribute,
        public string $emailAttribute,
        public string $idAttribute,
        public bool $createsAccounts,
        public ?int $workspaceId,
        public array $groupRoles,
        public ?MemberRole $defaultRole,
        public bool $syncsHourly,
    ) {}

    public static function fromConfig(): self
    {
        return self::fromArray((array) config('monitor.directory'));
    }

    /**
     * Reads the names of the config and the names of the settings form alike.
     *
     * @param  array<string, mixed>  $values
     */
    public static function fromArray(#[SensitiveParameter] array $values): self
    {
        $config = [];

        foreach ($values as $name => $value) {
            $config[Str::snake($name)] = $value;
        }

        $text = fn (string $name): string => trim((string) ($config[$name] ?? ''));

        return new self(
            isEnabled: (bool) ($config['is_enabled'] ?? false),
            label: $text('label'),
            hosts: array_values(array_filter(array_map(fn (mixed $host): string => trim((string) $host), (array) ($config['hosts'] ?? [])))),
            port: (int) ($config['port'] ?? 636),
            encryption: DirectoryEncryption::tryFrom($text('encryption')),
            verifiesCertificate: (bool) ($config['verifies_certificate'] ?? true),
            caCertificate: $text('ca_certificate'),
            baseDn: $text('base_dn'),
            bindUsername: $text('bind_username'),
            bindPassword: (string) ($config['bind_password'] ?? ''),
            userFilter: $text('user_filter'),
            usernameAttribute: strtolower($text('username_attribute')),
            nameAttribute: strtolower($text('name_attribute')),
            emailAttribute: strtolower($text('email_attribute')),
            idAttribute: strtolower($text('id_attribute')),
            createsAccounts: (bool) ($config['creates_accounts'] ?? false),
            workspaceId: isset($config['workspace_id']) ? (int) $config['workspace_id'] : null,
            groupRoles: self::groupRoles((array) ($config['group_roles'] ?? [])),
            defaultRole: MemberRole::tryFrom($text('default_role')),
            syncsHourly: (bool) ($config['syncs_hourly'] ?? true),
        );
    }

    /**
     * A password never leaves this server unencrypted, and a user name without a password never signs in as nobody.
     *
     * @throws DirectoryException
     */
    public function assertUsable(): void
    {
        $isLocal = array_diff(array_map(strtolower(...), $this->hosts), self::LOCAL_HOSTS) === [];

        $fault = match (true) {
            $this->hosts === [] || $this->baseDn === '' => __('Enter the server of the directory and the place where its people are.'),
            preg_grep(self::HOST, $this->hosts, PREG_GREP_INVERT) !== [] => __('Enter the directory servers as host names without a protocol or a port.'),
            preg_grep(self::ATTRIBUTE, $this->attributes(), PREG_GREP_INVERT) !== [] => __('A name of an attribute of the directory is missing or not valid.'),
            $this->encryption === null => __('Choose how the connection to the directory is encrypted.'),
            $this->encryption === DirectoryEncryption::None && ! $isLocal => __('Passwords would travel to the directory unencrypted. Choose StartTLS or LDAPS.'),
            ($this->bindUsername === '') !== ($this->bindPassword === '') => __('Enter both the user name and the password this server uses in the directory.'),
            default => null,
        };

        if ($fault !== null) {
            throw DirectoryException::misconfigured($fault);
        }
    }

    /** @return list<string> */
    public function attributes(): array
    {
        return [$this->usernameAttribute, $this->nameAttribute, $this->emailAttribute, $this->idAttribute];
    }

    public function fingerprint(): string
    {
        return hash('sha256', (string) json_encode([$this->hosts, $this->port, $this->encryption, $this->baseDn, $this->bindUsername]));
    }

    /**
     * @param  array<mixed>  $rows
     * @return list<array{group: string, role: MemberRole}>
     */
    private static function groupRoles(array $rows): array
    {
        $roles = [];

        foreach ($rows as $row) {
            $group = trim((string) ($row['group'] ?? ''));
            $role = MemberRole::tryFrom((string) ($row['role'] ?? ''));

            if ($group !== '' && $role !== null) {
                $roles[] = ['group' => $group, 'role' => $role];
            }
        }

        return $roles;
    }
}
