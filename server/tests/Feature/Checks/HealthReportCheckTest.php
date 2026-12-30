<?php

declare(strict_types=1);

use App\Core\Enums\ServiceStatus;
use App\Modules\Checks\Checks\HealthReportCheck;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function healthResult(string $body, int $status = 200)
{
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response($body, $status)]);

    return app(HealthReportCheck::class)->run(['url' => 'https://shop.example.com/healthz']);
}

it('reads the status of the report', function (string $body, int $httpStatus, ServiceStatus $expected) {
    expect(healthResult($body, $httpStatus)->status)->toBe($expected);
    Http::assertSent(fn (Request $request) => str_contains($request->header('Accept')[0], 'application/health+json'));
})->with([
    ['{"status":"pass"}', 200, ServiceStatus::Ok],
    ['{"status":"UP"}', 200, ServiceStatus::Ok],
    ['{"status":"warn"}', 200, ServiceStatus::Warning],
    ['{"status":"fail"}', 503, ServiceStatus::Critical],
    ['{"status":"pass"}', 500, ServiceStatus::Critical],
    ['{"status":["pass"]}', 200, ServiceStatus::Critical],
    ['<html>', 200, ServiceStatus::Critical],
    ['"pass"', 200, ServiceStatus::Critical],
]);

it('names the affected parts without their output', function () {
    $result = healthResult(json_encode(['status' => 'fail', 'checks' => [
        'database:connection' => [['status' => 'fail', 'output' => 'password wrong']],
        'cache:latency' => [['status' => 'pass']],
        "queue\u{202E}\n" => [['status' => 'warn'], 'text'],
        'broken' => 'text',
    ]]), 503);

    expect($result->summary)->toBe('The service reports a failure. Affected: database:connection, queue.');
});
