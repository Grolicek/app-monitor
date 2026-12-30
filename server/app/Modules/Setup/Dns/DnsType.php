<?php

declare(strict_types=1);

namespace App\Modules\Setup\Dns;

enum DnsType: int
{
    case A = 1;
    case Cname = 5;
    case Mx = 15;
    case Srv = 33;
}
