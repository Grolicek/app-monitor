<?php

declare(strict_types=1);

namespace App\Modules\Setup\Suggestions;

use App\Models\Workspace;
use App\Modules\Setup\Dns\DnsLookup;
use App\Modules\Setup\Dns\DnsRecord;
use App\Modules\Setup\Dns\DnsType;
use App\Modules\Setup\Hints\HostHints;

/**
 * Finds the directory servers of the company the way its computers do, and asks one of them where people are.
 */
final readonly class DirectorySuggestions implements SuggestsValues
{
    private const string SECTION = 'directory';

    private const int MOST_SERVERS = 3;

    private const int ASKED_SERVERS = 2;

    private const array OF_OTHER_DIRECTORIES = [
        'userFilter' => '(objectClass=person)',
        'usernameAttribute' => 'uid',
        'nameAttribute' => 'cn',
        'emailAttribute' => 'mail',
        'idAttribute' => 'entryUUID',
    ];

    public function __construct(private HostHints $hints, private DnsLookup $dns, private RootEntryReader $directory) {}

    public function suggest(Asker $asker): array
    {
        return [...$this->connection($asker), ...$this->workspace()];
    }

    /** @return list<Suggestion> */
    private function connection(Asker $asker): array
    {
        foreach (array_unique(array_filter([$this->hints->domain(), $asker->mailDomain()])) as $domain) {
            foreach (["_ldap._tcp.dc._msdcs.{$domain}", "_ldap._tcp.{$domain}"] as $service) {
                $hosts = $this->hosts($service);

                if ($hosts !== []) {
                    return [new Suggestion(self::SECTION, 'hosts', $hosts, Place::Dns), ...$this->people($hosts, $domain)];
                }
            }
        }

        return [];
    }

    /** @return list<string> */
    private function hosts(string $service): array
    {
        $targets = array_map(fn (DnsRecord $record): string => $record->target, $this->dns->ask($service, DnsType::Srv));

        return array_slice(array_values(array_unique($targets)), 0, self::MOST_SERVERS);
    }

    /**
     * @param  list<string>  $hosts
     * @return list<Suggestion>
     */
    private function people(array $hosts, string $domain): array
    {
        $root = null;

        foreach (array_slice($hosts, 0, self::ASKED_SERVERS) as $host) {
            $root ??= $this->directory->read($host);
        }

        if ($root === null) {
            return [new Suggestion(self::SECTION, 'baseDn', 'DC='.str_replace('.', ',DC=', $domain), Place::Dns)];
        }

        $suggestions = [new Suggestion(self::SECTION, 'baseDn', $root->baseDn, Place::Directory)];

        foreach ($root->isActiveDirectory ? [] : self::OF_OTHER_DIRECTORIES as $field => $value) {
            $suggestions[] = new Suggestion(self::SECTION, $field, $value, Place::Directory);
        }

        return $suggestions;
    }

    /** @return list<Suggestion> */
    private function workspace(): array
    {
        $ids = Workspace::query()->withoutDemo()->limit(2)->pluck('id');

        return $ids->count() === 1 ? [new Suggestion(self::SECTION, 'workspaceId', $ids[0], Place::Setup)] : [];
    }
}
