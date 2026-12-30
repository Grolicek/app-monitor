<?php

declare(strict_types=1);

namespace App\Modules\Account\Directory;

use LdapRecord\Connection;

interface DirectoryConnector
{
    /** @throws DirectoryException */
    public function open(DirectorySettings $settings): Connection;
}
