<?php

declare(strict_types=1);

namespace Monitor\Laravel\Health;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Monitor\Laravel\Settings;

final readonly class HealthController
{
    private const array FORWARDING_HEADERS = ['X-Forwarded-For', 'X-Forwarded-Host', 'X-Forwarded-Proto', 'X-Real-IP', 'Forwarded', 'Via', 'CF-Connecting-IP'];

    public function __construct(private HealthReport $report, private Settings $settings) {}

    public function __invoke(Request $request): JsonResponse
    {
        if (! $this->mayRead($request)) {
            abort(404);
        }

        $report = $this->report->read();

        return new JsonResponse(
            [...$report, 'checks' => (object) $report['checks']],
            $report['status'] === HealthStatus::Fail->value ? 503 : 200,
            ['Content-Type' => 'application/health+json', 'Cache-Control' => 'no-store'],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    private function mayRead(Request $request): bool
    {
        if ($this->settings->healthToken !== '') {
            return hash_equals($this->settings->healthToken, (string) $request->bearerToken());
        }

        return $this->comesFromThisHost($request);
    }

    /**
     * A proxy on this host also connects from the loopback address, so a forwarded request is refused.
     */
    private function comesFromThisHost(Request $request): bool
    {
        foreach (self::FORWARDING_HEADERS as $header) {
            if ($request->headers->has($header)) {
                return false;
            }
        }

        $address = (string) $request->server->get('REMOTE_ADDR');

        return $address === '::1' || str_starts_with($address, '127.') || str_starts_with($address, '::ffff:127.');
    }
}
