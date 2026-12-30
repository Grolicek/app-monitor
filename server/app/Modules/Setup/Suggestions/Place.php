<?php

declare(strict_types=1);

namespace App\Modules\Setup\Suggestions;

/** Where a filled in value was found. The interface names the place beside the field. */
enum Place: string
{
    case Host = 'host';
    case Request = 'request';
    case Browser = 'browser';
    case Dns = 'dns';
    case Address = 'address';
    case Directory = 'directory';
    case Setup = 'setup';
}
