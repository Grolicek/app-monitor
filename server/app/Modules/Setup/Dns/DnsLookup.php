<?php

declare(strict_types=1);

namespace App\Modules\Setup\Dns;

interface DnsLookup
{
    /**
     * The records of a name, the most important one first. A failure gives none.
     *
     * @return list<DnsRecord>
     */
    public function ask(string $name, DnsType $type): array;
}
