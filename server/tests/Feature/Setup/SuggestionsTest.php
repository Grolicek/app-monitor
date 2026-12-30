<?php

declare(strict_types=1);

use App\Core\Http\HostResolver;
use App\Core\Http\SafeAddress;
use App\Models\User;
use App\Modules\Setup\Dns\DnsType;
use App\Modules\Setup\Suggestions\LdapRootEntryReader;
use App\Modules\Setup\Suggestions\RootEntry;
use App\Modules\Setup\Suggestions\RootEntryReader;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeDns;
use Tests\Support\FixedHostResolver;

const TENANT = '11111111-2222-3333-4444-555555555555';

/** @param  array<string, mixed>  $query */
function suggestions(string $step, array $query = []): array
{
    return test()->getJson('/api/v1/system/setup/suggestions?'.http_build_query(['step' => $step, ...$query]))->assertOk()->json('data');
}

function rootEntry(?RootEntry $entry): object
{
    $reader = new class($entry) implements RootEntryReader
    {
        /** @var list<string> */
        public array $asked = [];

        public function __construct(private readonly ?RootEntry $entry) {}

        public function read(string $host): ?RootEntry
        {
            $this->asked[] = $host;

            return $this->entry;
        }
    };
    app()->instance(RootEntryReader::class, $reader);

    return $reader;
}

beforeEach(function () {
    $user = User::factory()->create(['email' => 'anna@example.com', 'locale' => 'sk']);
    $user->forceFill(['is_administrator' => true])->save();
    $this->actingAs($user);
    $this->dns = FakeDns::install();
    Http::preventStrayRequests();
    rootEntry(null);
});

it('fills in the address, the language and the time zone', function () {
    config(['monitor.hints.timezone' => 'Europe/Prague']);

    expect(suggestions('general', ['timezone' => 'Europe/Bratislava', 'origin' => 'https://localhost:8443']))->toBe(['general' => [
        'url' => ['value' => 'https://localhost:8443', 'from' => 'request'],
        'locale' => ['value' => 'sk', 'from' => 'browser'],
        'timezone' => ['value' => 'Europe/Bratislava', 'from' => 'browser'],
    ]])->and(suggestions('general')['general']['timezone'])->toBe(['value' => 'Europe/Prague', 'from' => 'host']);
});

it('prefers the name of the host to its number when the name leads there', function () {
    config(['monitor.hints.hostname' => 'Watch', 'monitor.hints.domain' => 'corp.example.com']);
    $ask = fn (): array => $this->getJson('http://192.0.2.10:8080/api/v1/system/setup/suggestions?step=general')->json('data.general.url');

    expect($ask())->toBe(['value' => 'http://192.0.2.10:8080', 'from' => 'request']);
    $this->dns->add('watch.corp.example.com', DnsType::A, '192.0.2.10');
    expect($ask())->toBe(['value' => 'http://watch.corp.example.com:8080', 'from' => 'host']);
});

it('treats hints and the query as hostile text', function (array $hints, array $query) {
    config(['monitor.hints' => $hints]);
    $values = suggestions('general', $query)['general'];

    expect($values)->not->toHaveKey('timezone')->and($values['url']['value'])->toBe(config('app.url'));
    suggestions('sign-in', $query);
    suggestions('mail', $query);
})->with([
    'hints' => [['timezone' => 'Mars/One', 'locale' => '<b>', 'hostname' => "a\nb", 'domain' => 'x y', 'engine' => '; rm', 'repository' => '$(id)'], []],
    'arrays' => [['timezone' => ['a'], 'domain' => ['b'], 'hostname' => ['c']], ['timezone' => ['a'], 'origin' => ['b']]],
    'query' => [[], ['timezone' => "Europe/Bratislava'--", 'origin' => 'https://evil.example.com']],
    'address with more' => [[], ['timezone' => 'x', 'origin' => 'http://localhost/path?x=1']],
    'address with a name' => [[], ['timezone' => 'x', 'origin' => 'http://eve@localhost']],
]);

it('finds the directory through DNS and its root entry', function () {
    config(['monitor.hints.domain' => 'corp.example.com']);
    $this->dns->add('_ldap._tcp.dc._msdcs.corp.example.com', DnsType::Srv, 'dc1.corp.example.com', port: 389)
        ->add('_ldap._tcp.dc._msdcs.corp.example.com', DnsType::Srv, 'dc2.corp.example.com', port: 389);
    rootEntry(RootEntry::from('DC=corp,DC=example,DC=com', []));

    expect(suggestions('sign-in')['directory'])->toMatchArray([
        'hosts' => ['value' => ['dc1.corp.example.com', 'dc2.corp.example.com'], 'from' => 'dns'],
        'baseDn' => ['value' => 'DC=corp,DC=example,DC=com', 'from' => 'directory'],
    ])->not->toHaveKey('usernameAttribute');
});

it('uses the domain of the address and names the attributes of other directories', function () {
    $this->dns->add('_ldap._tcp.example.com', DnsType::Srv, 'ldap.example.com', port: 389);
    rootEntry(RootEntry::from(null, ['cn=config', 'dc=example,dc=com']));

    expect(suggestions('sign-in')['directory'])->toMatchArray([
        'baseDn' => ['value' => 'dc=example,dc=com', 'from' => 'directory'],
        'usernameAttribute' => ['value' => 'uid', 'from' => 'directory'],
        'idAttribute' => ['value' => 'entryUUID', 'from' => 'directory'],
    ]);
});

it('guesses the place of people when the directory says nothing, after two servers', function () {
    foreach (['a', 'b', 'c', 'd'] as $name) {
        $this->dns->add('_ldap._tcp.example.com', DnsType::Srv, "{$name}.example.com");
    }

    $reader = rootEntry(null);
    $values = suggestions('sign-in')['directory'];

    expect($values['hosts']['value'])->toHaveCount(3)->and($values['baseDn'])->toBe(['value' => 'DC=example,DC=com', 'from' => 'dns'])
        ->and($reader->asked)->toBe(['a.example.com', 'b.example.com']);
});

it('drops a root entry that is no name', function (?string $default, array $contexts) {
    expect(RootEntry::from($default, $contexts))->toBeNull();
})->with([
    [null, []], ['<script>', []], ["DC=a\nb", []], ["DC=\xff", []], [str_repeat('DC=a,', 200).'DC=b', ['']],
]);

it('asks no directory in a forbidden network', function (string $address, bool $allowsPrivate) {
    config(['monitor.network.allow_private' => $allowsPrivate]);
    app()->instance(HostResolver::class, new FixedHostResolver(['dc.example.com' => [$address]]));
    $startedAt = hrtime(true);

    expect(app(LdapRootEntryReader::class)->read('dc.example.com'))->toBeNull()
        ->and(fn () => app(SafeAddress::class)->addressesOf('dc.example.com'))->toThrow(InvalidArgumentException::class)
        ->and((hrtime(true) - $startedAt) / 1e9)->toBeLessThan(1.0);
})->with([['169.254.169.254', true], ['10.0.0.5', false], ['::ffff:169.254.169.254', true]]);

it('recognises Microsoft 365 and its tenant', function (callable $record) {
    $record($this->dns);
    Http::fake(['login.microsoftonline.com/example.com/*' => Http::response(['issuer' => 'https://login.microsoftonline.com/'.TENANT.'/v2.0'])]);

    expect(suggestions('mail')['mail'])->toMatchArray([
        'driver' => ['value' => 'graph', 'from' => 'dns'],
        'tenant' => ['value' => TENANT, 'from' => 'dns'],
        'mailbox' => ['value' => 'anna@example.com', 'from' => 'address'],
    ])->and(suggestions('sign-in')['sso'])->toMatchArray([
        'label' => ['value' => 'Microsoft', 'from' => 'dns'],
        'issuer' => ['value' => 'https://login.microsoftonline.com/'.TENANT.'/v2.0', 'from' => 'dns'],
    ]);
})->with([
    'mail' => [fn (FakeDns $dns) => $dns->add('example.com', DnsType::Mx, 'example-com.mail.protection.outlook.com')],
    'a filter in front' => [fn (FakeDns $dns) => $dns->add('example.com', DnsType::Mx, 'filter.example.net')->add('autodiscover.example.com', DnsType::Cname, 'autodiscover.outlook.com')],
]);

it('believes no tenant of a strange shape and no provider with a similar name', function () {
    $this->dns->add('example.com', DnsType::Mx, 'x.mail.protection.outlook.com');
    Http::fake(['*' => Http::response(['issuer' => 'https://evil.example.com/'.TENANT.'/v2.0'])]);
    expect(suggestions('mail')['mail']['tenant']['value'])->toBe('example.com')->and(suggestions('sign-in'))->not->toHaveKey('sso');

    $this->actingAs(tap(User::factory()->create(['email' => 'eve@example.org']))->forceFill(['is_administrator' => true]));
    $this->dns->add('example.org', DnsType::Mx, 'evilgoogle.com');
    expect(suggestions('mail')['mail']['host']['value'])->toBe('evilgoogle.com');
});

it('finds the mail server', function (callable $record, array $expected) {
    $record($this->dns);
    $values = suggestions('mail')['mail'];

    expect([$values['driver']['value'], $values['host']['value'], $values['port']['value'], $values['encryption']['value']])->toBe(['smtp', ...$expected]);
})->with([
    'Google' => [fn (FakeDns $dns) => $dns->add('example.com', DnsType::Mx, 'aspmx.l.google.com'), ['smtp.gmail.com', 587, 'starttls']],
    'own record with TLS' => [fn (FakeDns $dns) => $dns->add('_submissions._tcp.example.com', DnsType::Srv, 'out.example.com', port: 465), ['out.example.com', 465, 'tls']],
    'own record' => [fn (FakeDns $dns) => $dns->add('_submission._tcp.example.com', DnsType::Srv, 'out.example.com', port: 587), ['out.example.com', 587, 'starttls']],
    'autodiscover' => [fn (FakeDns $dns) => $dns->add('_autodiscover._tcp.example.com', DnsType::Srv, 'exchange.example.com', port: 443), ['exchange.example.com', 587, 'starttls']],
    'usual name' => [fn (FakeDns $dns) => $dns->add('example.com', DnsType::Mx, 'in.example.com')->add('smtp.example.com', DnsType::A, '192.0.2.1'), ['smtp.example.com', 587, 'starttls']],
    'incoming server' => [fn (FakeDns $dns) => $dns->add('example.com', DnsType::Mx, 'in.example.com'), ['in.example.com', 587, 'starttls']],
]);

it('looks nothing up for an address without a public domain', function () {
    $this->actingAs(tap(User::factory()->create(['email' => 'root@localhost']))->forceFill(['is_administrator' => true]));

    expect(suggestions('mail')['mail'])->not->toHaveKey('driver')->and($this->dns->questions)->toBe([]);
});

it('answers only administrators', function () {
    $this->actingAs(User::factory()->create())->getJson('/api/v1/system/setup/suggestions')->assertForbidden();
});
