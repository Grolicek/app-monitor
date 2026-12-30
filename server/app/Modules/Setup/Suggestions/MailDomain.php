<?php

declare(strict_types=1);

namespace App\Modules\Setup\Suggestions;

use App\Core\Http\BoundedSink;
use App\Core\Http\SafeAddress;
use App\Modules\Setup\Dns\DnsLookup;
use App\Modules\Setup\Dns\DnsRecord;
use App\Modules\Setup\Dns\DnsType;
use Illuminate\Http\Client\ConnectionException;
use InvalidArgumentException;

/**
 * Tells from public records who takes care of the mail and the accounts of a domain.
 */
final class MailDomain
{
    private const array MICROSOFT = ['mail.protection.outlook.com', 'mx.microsoft', 'autodiscover.outlook.com'];

    private const array GOOGLE = ['google.com', 'googlemail.com'];

    private const string MICROSOFT_SIGN_IN = 'https://login.microsoftonline.com';

    private const int TIMEOUT_SECONDS = 3;

    private const int LARGEST_ANSWER_BYTES = 100_000;

    /** @var array<string, list<DnsRecord>> */
    private array $answers = [];

    /** @var array<string, string|null> */
    private array $tenants = [];

    public function __construct(private readonly DnsLookup $dns, private readonly SafeAddress $addresses) {}

    public function usesMicrosoft(string $domain): bool
    {
        return $this->leadsTo(self::MICROSOFT, $this->records($domain, DnsType::Mx))
            || $this->leadsTo(self::MICROSOFT, $this->records("autodiscover.{$domain}", DnsType::Cname));
    }

    public function usesGoogle(string $domain): bool
    {
        return $this->leadsTo(self::GOOGLE, $this->records($domain, DnsType::Mx));
    }

    /**
     * The identifier of the company at Microsoft, which anybody may look up by its domain.
     */
    public function microsoftTenant(string $domain): ?string
    {
        if (! array_key_exists($domain, $this->tenants)) {
            $this->tenants[$domain] = $this->askForTenant($domain);
        }

        return $this->tenants[$domain];
    }

    /**
     * The server that accepts mail from people, by the records made for it and then by the usual names.
     *
     * @return array{host: string, port: int, encryption: 'starttls'|'tls'}|null
     */
    public function outgoingServer(string $domain): ?array
    {
        $tls = $this->records("_submissions._tcp.{$domain}", DnsType::Srv)[0] ?? null;

        if ($tls !== null && $tls->port > 0) {
            return ['host' => $tls->target, 'port' => $tls->port, 'encryption' => 'tls'];
        }

        $submission = $this->records("_submission._tcp.{$domain}", DnsType::Srv)[0] ?? null;

        if ($submission !== null && $submission->port > 0) {
            return ['host' => $submission->target, 'port' => $submission->port, 'encryption' => 'starttls'];
        }

        $host = $this->records("_autodiscover._tcp.{$domain}", DnsType::Srv)[0]->target
            ?? $this->existing("smtp.{$domain}")
            ?? $this->existing("mail.{$domain}")
            ?? $this->records($domain, DnsType::Mx)[0]->target
            ?? null;

        return $host === null ? null : ['host' => $host, 'port' => 587, 'encryption' => 'starttls'];
    }

    private function existing(string $name): ?string
    {
        return $this->records($name, DnsType::A) === [] ? null : $name;
    }

    /** @return list<DnsRecord> */
    private function records(string $name, DnsType $type): array
    {
        return $this->answers["{$type->name} {$name}"] ??= $this->dns->ask($name, $type);
    }

    /**
     * @param  list<string>  $providers
     * @param  list<DnsRecord>  $records
     */
    private function leadsTo(array $providers, array $records): bool
    {
        return array_any($records, fn (DnsRecord $record): bool => array_any(
            $providers,
            fn (string $provider): bool => $record->target === $provider || str_ends_with($record->target, ".{$provider}"),
        ));
    }

    private function askForTenant(string $domain): ?string
    {
        $address = self::MICROSOFT_SIGN_IN."/{$domain}/v2.0/.well-known/openid-configuration";

        try {
            $issuer = $this->addresses->client($address)
                ->timeout(self::TIMEOUT_SECONDS)
                ->connectTimeout(self::TIMEOUT_SECONDS)
                ->sink(BoundedSink::open(self::LARGEST_ANSWER_BYTES))
                ->get($address)
                ->json('issuer');
        } catch (ConnectionException|InvalidArgumentException) {
            return null;
        }

        $isTenant = is_string($issuer) && preg_match('~^https://login\.microsoftonline\.com/([0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})/v2\.0$~D', $issuer, $match) === 1;

        return $isTenant ? $match[1] : null;
    }
}
