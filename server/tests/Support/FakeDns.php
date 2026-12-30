<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Setup\Dns\DnsLookup;
use App\Modules\Setup\Dns\DnsRecord;
use App\Modules\Setup\Dns\DnsType;

final class FakeDns implements DnsLookup
{
    /** @var array<string, list<DnsRecord>> */
    private array $records = [];

    /** @var list<string> */
    public array $questions = [];

    public static function install(): self
    {
        $dns = new self;
        app()->instance(DnsLookup::class, $dns);

        return $dns;
    }

    public function add(string $name, DnsType $type, string $target, int $priority = 0, int $port = 0): self
    {
        $record = DnsRecord::to($target, $priority, port: $port);

        if ($record !== null) {
            $this->records["{$type->name} {$name}"][] = $record;
        }

        return $this;
    }

    public function ask(string $name, DnsType $type): array
    {
        $this->questions[] = $name;

        return $this->records["{$type->name} {$name}"] ?? [];
    }
}
