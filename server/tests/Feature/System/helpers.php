<?php

declare(strict_types=1);

use App\Models\User;
use Tests\Feature\Api\Office;

function administrator(): User
{
    $user = Office::open('home')->user;
    $user->forceFill(['is_administrator' => true])->save();

    return $user;
}

/** @return array<string, mixed> */
function smtpSettings(array $changes = []): array
{
    return [
        'driver' => 'smtp', 'fromAddress' => 'monitor@example.com', 'fromName' => 'Watch', 'host' => 'smtp.example.com', 'port' => 587,
        'encryption' => 'starttls', 'username' => 'monitor', 'password' => 'mail-secret-1', ...$changes,
    ];
}

/** @return array<string, mixed> */
function directorySettings(array $changes = []): array
{
    return [
        'isEnabled' => true, 'label' => 'Company', 'hosts' => ['dc1.example.com'], 'port' => 636, 'encryption' => 'ldaps',
        'verifiesCertificate' => true, 'baseDn' => 'DC=example,DC=com', 'bindUsername' => 'reader', 'bindPassword' => 'bind-secret-1',
        'userFilter' => '(objectClass=user)', 'usernameAttribute' => 'sAMAccountName', 'nameAttribute' => 'displayName',
        'emailAttribute' => 'mail', 'idAttribute' => 'objectGUID', 'createsAccounts' => false,
        'groupRoles' => [['group' => 'CN=Admins,DC=example,DC=com', 'role' => 'owner']], 'defaultRole' => null, 'syncsHourly' => true, ...$changes,
    ];
}
