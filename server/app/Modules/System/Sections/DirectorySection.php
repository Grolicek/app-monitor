<?php

declare(strict_types=1);

namespace App\Modules\System\Sections;

use App\Core\Contracts\DescribesFields;
use App\Core\Contracts\SystemSection;
use App\Core\Contracts\TestsSettings;
use App\Core\Data\TestOutcome;
use App\Core\Enums\MemberRole;
use App\Modules\Account\Directory\DirectoryTest;
use Illuminate\Validation\Rule;

final readonly class DirectorySection implements DescribesFields, SystemSection, TestsSettings
{
    private const string ATTRIBUTE = 'regex:/^[A-Za-z][A-Za-z0-9.;\-]*$/';

    private const int LONGEST_USERNAME = 255;

    public function __construct(private DirectoryTest $directory) {}

    public static function key(): string
    {
        return 'directory';
    }

    public static function rules(): array
    {
        $whenEnabled = new RequiredWhen(['isEnabled' => true]);
        $roles = array_column(MemberRole::cases(), 'value');

        return [
            'isEnabled' => ['required', 'boolean'],
            'label' => ['nullable', $whenEnabled, 'string', 'max:60'],
            'passwordUrl' => ['nullable', 'string', 'max:500', 'url:http,https'],
            'hosts' => ['nullable', $whenEnabled, 'array', 'list', 'max:10'],
            'hosts.*' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9._:\-\[\]]+$/'],
            'port' => ['nullable', $whenEnabled, 'integer', 'between:1,65535'],
            'encryption' => ['nullable', $whenEnabled, Rule::in(['none', 'starttls', 'ldaps'])],
            'verifiesCertificate' => ['boolean'],
            'caCertificate' => ['nullable', 'string', 'max:100000', 'regex:/-----BEGIN CERTIFICATE-----/', 'not_regex:/PRIVATE KEY-----/'],
            'baseDn' => ['nullable', $whenEnabled, 'string', 'max:500'],
            'bindUsername' => ['nullable', 'string', 'max:500'],
            'bindPassword' => ['nullable', 'string', 'max:1000'],
            'userFilter' => ['nullable', 'string', 'max:1000', 'starts_with:(', 'ends_with:)'],
            'usernameAttribute' => ['nullable', $whenEnabled, 'string', 'max:100', self::ATTRIBUTE],
            'nameAttribute' => ['nullable', $whenEnabled, 'string', 'max:100', self::ATTRIBUTE],
            'emailAttribute' => ['nullable', $whenEnabled, 'string', 'max:100', self::ATTRIBUTE],
            'idAttribute' => ['nullable', $whenEnabled, 'string', 'max:100', self::ATTRIBUTE],
            'createsAccounts' => ['boolean'],
            'workspaceId' => ['nullable', new RequiredWhen(['isEnabled' => true, 'createsAccounts' => true]), 'integer', 'exists:workspaces,id'],
            'groupRoles' => ['nullable', 'array', 'list', 'max:100'],
            'groupRoles.*.group' => ['required', 'string', 'max:500'],
            'groupRoles.*.role' => ['required', Rule::in($roles)],
            'defaultRole' => ['nullable', Rule::in($roles)],
            'syncsHourly' => ['boolean'],
        ];
    }

    public static function fields(): array
    {
        return [
            'isEnabled' => ['default' => false],
            'label' => ['default' => 'Active Directory'],
            'hosts' => ['type' => 'text_list', 'default' => [], 'isAddress' => true],
            'port' => ['default' => 636],
            'encryption' => ['default' => 'ldaps', 'isAddress' => true],
            'verifiesCertificate' => ['default' => true, 'isAddress' => true],
            'userFilter' => ['default' => '(&(objectCategory=person)(objectClass=user))'],
            'usernameAttribute' => ['default' => 'sAMAccountName'],
            'nameAttribute' => ['default' => 'displayName'],
            'emailAttribute' => ['default' => 'mail'],
            'idAttribute' => ['default' => 'objectGUID'],
            'createsAccounts' => ['default' => false],
            'groupRoles' => ['type' => 'group_role_list', 'default' => []],
            'syncsHourly' => ['default' => true],
        ];
    }

    public static function configPaths(): array
    {
        return [
            'isEnabled' => 'monitor.directory.is_enabled',
            'label' => 'monitor.directory.label',
            'passwordUrl' => 'monitor.directory.password_url',
            'hosts' => 'monitor.directory.hosts',
            'port' => 'monitor.directory.port',
            'encryption' => 'monitor.directory.encryption',
            'verifiesCertificate' => 'monitor.directory.verifies_certificate',
            'caCertificate' => 'monitor.directory.ca_certificate',
            'baseDn' => 'monitor.directory.base_dn',
            'bindUsername' => 'monitor.directory.bind_username',
            'bindPassword' => 'monitor.directory.bind_password',
            'userFilter' => 'monitor.directory.user_filter',
            'usernameAttribute' => 'monitor.directory.username_attribute',
            'nameAttribute' => 'monitor.directory.name_attribute',
            'emailAttribute' => 'monitor.directory.email_attribute',
            'idAttribute' => 'monitor.directory.id_attribute',
            'createsAccounts' => 'monitor.directory.creates_accounts',
            'workspaceId' => 'monitor.directory.workspace_id',
            'groupRoles' => 'monitor.directory.group_roles',
            'defaultRole' => 'monitor.directory.default_role',
            'syncsHourly' => 'monitor.directory.syncs_hourly',
        ];
    }

    public function test(array $input): TestOutcome
    {
        $username = $input['username'] ?? null;
        $isUsable = is_string($username) && trim($username) !== '' && mb_strlen($username) <= self::LONGEST_USERNAME;

        return $this->directory->run(config('monitor.directory'), $isUsable ? trim($username) : null);
    }
}
