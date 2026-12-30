<?php

declare(strict_types=1);

use App\Modules\Mail\Graph\GraphFailure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Mail\TestCertificate;

require_once __DIR__.'/helpers.php';

beforeEach(function (): void {
    Http::preventStrayRequests();
    useGraph();
});

function decodeSegment(string $segment): string
{
    return (string) base64_decode(strtr($segment, '-_', '+/'), true);
}

/** Undoes the signature by hand, so the length of the salt is proven and not only accepted. */
function hasPssSignature(string $data, string $signature, string $certificate): bool
{
    openssl_public_decrypt($signature, $block, $certificate, OPENSSL_NO_PADDING);
    $hash = substr($block, -33, 32);
    $masked = substr($block, 0, -33);
    $mask = '';

    for ($counter = 0; strlen($mask) < strlen($masked); $counter++) {
        $mask .= hash('sha256', $hash.pack('N', $counter), true);
    }

    $plain = $masked ^ substr($mask, 0, strlen($masked));
    $plain[0] = chr(ord($plain[0]) & 0x7F);
    $salt = substr($plain, -32);

    return str_ends_with($block, "\xbc")
        && substr($plain, 0, -32) === str_repeat("\0", strlen($plain) - 33)."\x01"
        && hash_equals($hash, hash('sha256', str_repeat("\0", 8).hash('sha256', $data, true).$salt, true));
}

it('signs in with the secret and uses the token for the message', function (): void {
    fakeGraph();
    sendMail();

    Http::assertSentInOrder([
        fn (Request $request): bool => $request->url() === 'https://login.microsoftonline.com/tenant-1/oauth2/v2.0/token'
            && $request->data() === [
                'grant_type' => 'client_credentials', 'client_id' => 'client-1',
                'scope' => 'https://graph.microsoft.com/.default', 'client_secret' => SECRET,
            ],
        fn (Request $request): bool => $request->url() === 'https://graph.microsoft.com/v1.0/users/monitor%40example.com/sendMail'
            && $request->hasHeader('Authorization', 'Bearer '.TOKEN),
    ]);
});

it('signs in with a certificate, which wins over a secret', function (Closure $settings): void {
    $certificate = TestCertificate::create();
    useGraph($settings($certificate));
    fakeGraph();
    sendMail();

    $request = Http::recorded()->first()[0];
    [$header, $claims, $signature] = explode('.', $request['client_assertion']);
    $claims = json_decode(decodeSegment($claims), true);

    expect($request->data())->not->toHaveKey('client_secret')
        ->and($request['client_assertion_type'])->toBe('urn:ietf:params:oauth:client-assertion-type:jwt-bearer')
        ->and(json_decode(decodeSegment($header), true))->toBe([
            'alg' => 'PS256', 'typ' => 'JWT',
            'x5t#S256' => rtrim(strtr(base64_encode(openssl_x509_fingerprint($certificate->certificate, 'sha256', true)), '+/', '-_'), '='),
        ])
        ->and($claims)->toMatchArray(['aud' => $request->url(), 'iss' => 'client-1', 'sub' => 'client-1'])
        ->and($claims['exp'] - $claims['nbf'])->toBe(300)
        ->and($claims['jti'])->toBeUuid()
        ->and(hasPssSignature(implode('.', array_slice(explode('.', $request['client_assertion']), 0, 2)), decodeSegment($signature), $certificate->certificate))->toBeTrue();
})->with([
    'PEM in base64' => [fn (TestCertificate $made): array => [
        'certificate' => base64_encode($made->certificate), 'certificate_key' => base64_encode($made->key),
    ]],
    'one PEM with both parts' => [fn (TestCertificate $made): array => ['certificate' => base64_encode($made->certificate.$made->key)]],
    'files with a locked key' => [function (TestCertificate $made): array {
        return [
            'certificate' => temporaryFile($made->certificate), 'certificate_key' => temporaryFile($made->lockedKey),
            'certificate_passphrase' => TestCertificate::PASSPHRASE,
        ];
    }],
    'PFX in base64' => [fn (TestCertificate $made): array => [
        'certificate' => base64_encode($made->pfx), 'certificate_passphrase' => TestCertificate::PASSPHRASE,
    ]],
]);

it('signs with a key of an unusual length', function (): void {
    $made = TestCertificate::create(bits: 3072);
    useGraph(['certificate' => base64_encode($made->certificate.$made->key)]);
    fakeGraph();
    sendMail();

    $parts = explode('.', Http::recorded()->first()[0]['client_assertion']);
    expect(hasPssSignature("{$parts[0]}.{$parts[1]}", decodeSegment($parts[2]), $made->certificate))->toBeTrue();
});

it('explains a certificate that cannot be used and asks nobody', function (Closure $settings, string $text): void {
    $made = TestCertificate::create(days: 30);
    useGraph($settings($made));
    Http::fake();

    expect(failureText())->toContain($text);
    Http::assertNothingSent();
})->with([
    'missing file' => [fn (): array => ['certificate' => '/nowhere/monitor.pem'], 'cannot be read'],
    'no key' => [fn (TestCertificate $made): array => ['certificate' => base64_encode($made->certificate)], 'cannot be read'],
    'foreign key' => [fn (TestCertificate $made): array => [
        'certificate' => base64_encode($made->certificate), 'certificate_key' => base64_encode(TestCertificate::create()->key),
    ], 'cannot be read'],
    'wrong passphrase' => [fn (TestCertificate $made): array => [
        'certificate' => base64_encode($made->certificate), 'certificate_key' => base64_encode($made->lockedKey), 'certificate_passphrase' => 'wrong',
    ], 'cannot be read'],
    'missing passphrase' => [fn (TestCertificate $made): array => [
        'certificate' => base64_encode($made->certificate), 'certificate_key' => base64_encode($made->lockedKey),
    ], 'cannot be read'],
    'PFX with a wrong passphrase' => [fn (TestCertificate $made): array => ['certificate' => base64_encode($made->pfx)], 'cannot be read'],
    'expired' => [function (TestCertificate $made): array {
        test()->travel(31)->days();

        return ['certificate' => base64_encode($made->certificate.$made->key)];
    }, 'has expired'],
    'too early' => [function (TestCertificate $made): array {
        test()->travel(-2)->days();

        return ['certificate' => base64_encode($made->certificate.$made->key)];
    }, 'not valid yet'],
]);

it('reuses the token until five minutes before its end and stores it encrypted', function (): void {
    config(['cache.default' => 'database']);
    fakeGraph();
    sendMail();
    sendMail();
    Http::assertSentCount(3);

    expect(DB::table('cache')->pluck('value')->implode(' '))->not->toContain(TOKEN)->not->toContain(SECRET);

    $this->travel(3298)->seconds();
    sendMail();
    Http::assertSentCount(4);

    $this->travel(5)->seconds();
    sendMail();
    Http::assertSentCount(6);
});

it('asks for a new token after the credential changed', function (): void {
    fakeGraph();
    sendMail();
    useGraph(['client_secret' => 'another-secret']);
    sendMail();

    Http::assertSentCount(4);
});

it('explains a refused sign in without what Microsoft wrote', function (int $status, array $answer, string $text): void {
    Http::fake(['login.microsoftonline.com/*' => Http::response([...$answer, 'error_description' => 'AADSTS leaked '.SECRET], $status)]);

    expect(failureText())->toBe($text);
})->with([
    [401, ['error_codes' => [7000215]], 'Microsoft refused the client secret. Use its value, not its ID.'],
    [401, ['error_codes' => [7000222]], 'The client secret has expired.'],
    [400, ['error_codes' => [700016]], 'Microsoft does not know the app in this tenant. Check the client ID.'],
    [400, ['error_codes' => [90002]], 'Microsoft does not know the tenant.'],
    [401, ['error_codes' => [700027]], 'Microsoft refused the certificate. Upload the same certificate to the app registration.'],
    [400, ['error_codes' => [53003]], 'Microsoft refused the sign in with code AADSTS53003.'],
    [400, [], 'Microsoft refused the sign in.'],
    [200, [], 'Microsoft refused the sign in.'],
    [429, [], 'Microsoft limits the number of requests at the moment.'],
    [502, [], 'The service of Microsoft is not available at the moment.'],
]);

it('keeps every secret out of a failure and its trace', function (): void {
    $made = TestCertificate::create();
    useGraph(['certificate' => base64_encode($made->certificate), 'certificate_key' => base64_encode($made->lockedKey), 'certificate_passphrase' => TestCertificate::PASSPHRASE]);
    Http::fake(['login.microsoftonline.com/*' => Http::response(['error_codes' => [700027]], 401)]);

    try {
        sendMail();
        $this->fail('The message was sent.');
    } catch (GraphFailure $failure) {
        $assertion = Http::recorded()->first()[0]['client_assertion'];

        expect((string) $failure)->not->toContain($assertion)->not->toContain(SECRET)
            ->not->toContain(TestCertificate::PASSPHRASE)->not->toContain(substr(base64_encode($made->lockedKey), 0, 12))
            ->and($failure->getPrevious())->toBeNull()
            ->and($failure->getDebug())->toBe('');
    }
});

it('uses the addresses of a national cloud', function (): void {
    useGraph(['login_url' => 'https://login.microsoftonline.us/', 'graph_url' => 'https://graph.microsoft.us/']);
    Http::fake([
        'login.microsoftonline.us/*' => Http::response(['access_token' => TOKEN, 'expires_in' => 3599]),
        'graph.microsoft.us/*' => Http::response('', 202),
    ]);
    sendMail();

    expect(Http::recorded()->first()[0]['scope'])->toBe('https://graph.microsoft.us/.default');
});

it('sends nothing with an unfinished setup', function (): void {
    useGraph(['tenant' => '', 'client_secret' => null, 'graph_url' => 'http://graph.example.com']);
    Http::fake();

    expect(failureText())->toContain('MAIL_GRAPH_TENANT, MAIL_GRAPH_CLIENT_SECRET, MAIL_GRAPH_URL');
    Http::assertNothingSent();
});
