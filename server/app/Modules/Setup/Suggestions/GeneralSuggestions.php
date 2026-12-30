<?php

declare(strict_types=1);

namespace App\Modules\Setup\Suggestions;

use App\Modules\Setup\Dns\DnsLookup;
use App\Modules\Setup\Dns\DnsRecord;
use App\Modules\Setup\Dns\DnsType;
use App\Modules\Setup\Hints\HostHints;

final readonly class GeneralSuggestions implements SuggestsValues
{
    private const string SECTION = 'general';

    public function __construct(private HostHints $hints, private DnsLookup $dns) {}

    public function suggest(Asker $asker): array
    {
        return [
            $this->address($asker->address),
            $this->suggestion('locale', $asker->locale, Place::Browser, $this->hints->locale()),
            $this->suggestion('timezone', $asker->timezone, Place::Browser, $this->hints->timezone()),
        ];
    }

    /**
     * A name is easier to keep than an address of numbers, so the name of the host wins when it leads here.
     */
    private function address(string $address): Suggestion
    {
        $host = trim((string) parse_url($address, PHP_URL_HOST), '[]');
        $name = $this->hints->fullHostname();
        $isNumeric = filter_var($host, FILTER_VALIDATE_IP) !== false;

        if ($name !== null && $isNumeric && $this->leadsTo($name, $host)) {
            $port = parse_url($address, PHP_URL_PORT);

            return new Suggestion(self::SECTION, 'url', parse_url($address, PHP_URL_SCHEME)."://{$name}".($port === null ? '' : ":{$port}"), Place::Host);
        }

        return new Suggestion(self::SECTION, 'url', $address, Place::Request);
    }

    private function leadsTo(string $name, string $host): bool
    {
        return in_array($host, array_map(fn (DnsRecord $record): string => $record->target, $this->dns->ask($name, DnsType::A)), true);
    }

    private function suggestion(string $field, ?string $value, Place $place, ?string $ofHost): Suggestion
    {
        return $value === null
            ? new Suggestion(self::SECTION, $field, $ofHost, Place::Host)
            : new Suggestion(self::SECTION, $field, $value, $place);
    }
}
