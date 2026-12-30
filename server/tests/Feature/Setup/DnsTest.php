<?php

declare(strict_types=1);

use App\Modules\Setup\Dns\DnsMessage;
use App\Modules\Setup\Dns\DnsRecord;
use App\Modules\Setup\Dns\DnsType;
use App\Modules\Setup\Dns\QuickDnsLookup;

const ASKED = 'a.example.com';

function dnsName(string $name): string
{
    return implode('', array_map(fn (string $label): string => chr(strlen($label)).$label, explode('.', $name)))."\0";
}

/** @param  list<string>  $records */
function dnsReply(DnsType $type, array $records, int $id = 7, ?int $count = null, string $name = ASKED, int $flags = 0x8180): string
{
    return pack('n6', $id, $flags, 1, $count ?? count($records), 0, 0).dnsName($name).pack('n2', $type->value, 1).implode('', $records);
}

function dnsRow(DnsType $type, string $content, ?int $length = null, string $owner = "\xC0\x0C"): string
{
    return $owner.pack('n2Nn', $type->value, 1, 60, $length ?? strlen($content)).$content;
}

/** @return list<DnsRecord>|null */
function readReply(string $bytes, DnsType $type): ?array
{
    return DnsMessage::answer($bytes, 7, ASKED, $type);
}

it('writes a question that a name server understands', function () {
    expect(bin2hex(DnsMessage::question(7, 'example.com', DnsType::Mx)))
        ->toBe('000701000001000000000001'.'076578616d706c6503636f6d00'.'000f0001'.'0000290'.'4d0000000000000');
});

it('reads every type of record and follows pointers', function () {
    $srv = dnsRow(DnsType::Srv, pack('n3', 5, 10, 389)."\x02dc\xC0\x0E");
    expect(readReply(dnsReply(DnsType::Srv, [$srv]), DnsType::Srv))->toEqual([DnsRecord::to('dc.example.com', 5, 10, 389)])
        ->and(readReply(dnsReply(DnsType::Mx, [dnsRow(DnsType::Mx, pack('n', 3).dnsName('MX.example.com'))]), DnsType::Mx))->toEqual([DnsRecord::to('mx.example.com', 3)])
        ->and(readReply(dnsReply(DnsType::A, [dnsRow(DnsType::Cname, dnsName('b.example.com')), dnsRow(DnsType::A, "\x0A\x00\x00\x01")]), DnsType::A))->toEqual([DnsRecord::to('10.0.0.1')]);
});

it('drops an answer that belongs to a different question', function (string $bytes) {
    expect(readReply($bytes, DnsType::A))->toBeNull();
})->with([
    'id' => [dnsReply(DnsType::A, [], id: 8)],
    'name' => [dnsReply(DnsType::A, [], name: 'b.example.com')],
    'type' => [dnsReply(DnsType::Mx, [])],
    'question' => [dnsReply(DnsType::A, [], flags: 0x0100)],
]);

it('survives hostile bytes', function (string $bytes) {
    expect(readReply($bytes, DnsType::Cname) ?? [])->toBe([]);
})->with([
    'nothing' => [''],
    'a cut header' => ["\x00\x07\x81"],
    'more records than bytes' => [dnsReply(DnsType::Cname, [], count: 65535)],
    'a length beyond the end' => [dnsReply(DnsType::Cname, [dnsRow(DnsType::Cname, dnsName('x.y'), 9000)])],
    'a pointer to itself' => [dnsReply(DnsType::Cname, [dnsRow(DnsType::Cname, "\xC0\x2B")])],
    'a circle in the name' => [pack('n6', 7, 0x8180, 1, 1, 0, 0)."\xC0\x0C"],
    'a pointer beyond the end' => [dnsReply(DnsType::Cname, [dnsRow(DnsType::Cname, "\xFF\xFF")])],
    'markup' => [dnsReply(DnsType::Cname, [dnsRow(DnsType::Cname, dnsName('<script>.example'))])],
    'a line break' => [dnsReply(DnsType::Cname, [dnsRow(DnsType::Cname, "\x05a\nb c\0")])],
    'a dot inside a label' => [dnsReply(DnsType::Cname, [dnsRow(DnsType::Cname, "\x03a.b\0")])],
    'the root' => [dnsReply(DnsType::Cname, [dnsRow(DnsType::Cname, "\0")])],
]);

it('gives up quickly when no name server answers', function () {
    $file = tempnam(sys_get_temp_dir(), 'dns');
    file_put_contents($file, "search example.com\nnameserver 192.0.2.1\nnameserver 192.0.2.2\nnameserver 192.0.2.3\n");
    $startedAt = hrtime(true);

    expect((new QuickDnsLookup($file))->ask(ASKED, DnsType::A))->toBe([])
        ->and((hrtime(true) - $startedAt) / 1e9)->toBeLessThan(3.0);
    unlink($file);
});

it('asks no question with a name that is none', function (string $name) {
    expect((new QuickDnsLookup)->ask($name, DnsType::A))->toBe([]);
})->with(['', 'localhost', "a.example.com\n", 'a b.example.com', str_repeat('a', 64).'.example.com', '-.', '..']);
