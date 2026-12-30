<?php

declare(strict_types=1);

namespace App\Modules\Account\Directory;

enum DirectoryEncryption: string
{
    case None = 'none';
    case StartTls = 'starttls';
    case Ldaps = 'ldaps';
}
