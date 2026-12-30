<?php

declare(strict_types=1);

use App\Core\Enums\ServiceStatus;
use App\Core\Http\HostResolver;
use App\Models\Check;
use App\Models\Environment;
use App\Modules\Checks\Certificates\CertificateReader;
use App\Modules\Checks\Certificates\TlsCertificateReader;
use App\Modules\Checks\CheckFailure;
use App\Modules\Checks\CheckRunner;
use Carbon\CarbonImmutable;
use Tests\Support\FixedHostResolver;
use Tests\Support\LocalServer;

function certificateValidFor(int $days): void
{
    app()->instance(CertificateReader::class, new readonly class($days) implements CertificateReader
    {
        public function __construct(private int $days) {}

        public function expiresAt(string $host, int $port, int $timeoutSeconds): CarbonImmutable
        {
            return CarbonImmutable::now()->addDays($this->days);
        }
    });
}

function certificateCheck(array $limits = []): Check
{
    return Check::query()->create([
        'environment_id' => Environment::factory()->create(['limits' => $limits])->id,
        'type' => 'certificate',
        'name' => 'Certificate',
        'config' => ['host' => 'shop.example.com'],
    ])->refresh();
}

it('compares the days left with the default limits', function (int $days, ServiceStatus $expected) {
    $this->freezeTime();
    certificateValidFor($days);

    expect(app(CheckRunner::class)->run(certificateCheck())->status)->toBe($expected);
})->with([
    [22, ServiceStatus::Ok],
    [21, ServiceStatus::Warning],
    [8, ServiceStatus::Warning],
    [7, ServiceStatus::Critical],
    [-1, ServiceStatus::Critical],
]);

it('uses the limits of the environment', function () {
    $this->freezeTime();
    certificateValidFor(30);

    expect(app(CheckRunner::class)->run(certificateCheck(['certificate_warning_days' => 40]))->status)->toBe(ServiceStatus::Warning);
});

it('reads the date of a real certificate that nobody trusts', function () {
    $options = is_file($config = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf') ? ['config' => $config] : [];
    $key = openssl_pkey_new([...$options, 'private_key_bits' => 2048]);
    $request = openssl_csr_new(['commonName' => 'other.example.com'], $key, $options);
    openssl_x509_export(openssl_csr_sign($request, null, $key, 3, $options), $certificate);
    openssl_pkey_export($key, $privateKey, null, $options);
    $file = tempnam(sys_get_temp_dir(), 'certificate');
    file_put_contents($file, $certificate.$privateKey);

    $server = new LocalServer('tls-server.php', $file);
    $expiresAt = app(TlsCertificateReader::class)->expiresAt('localhost', $server->port, 5);
    unlink($file);

    expect($expiresAt->diffInHours(CarbonImmutable::now()->addDays(3), true))->toBeLessThan(1);
});

it('refuses a forbidden address', function () {
    $this->app->instance(HostResolver::class, new FixedHostResolver(['shop.example.com' => ['169.254.169.254']]));

    app(TlsCertificateReader::class)->expiresAt('shop.example.com', 443, 1);
})->throws(CheckFailure::class, 'never allowed');
