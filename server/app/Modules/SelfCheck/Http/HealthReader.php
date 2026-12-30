<?php

declare(strict_types=1);

namespace App\Modules\SelfCheck\Http;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Decides who sees the details of the health report. A request through a proxy on the same host comes from the
 * loopback address as well, so a forwarding header ends that trust.
 */
final class HealthReader
{
    private const array LOOPBACK = ['127.0.0.0/8', '::1'];

    private const array PROXY_HEADERS = ['Forwarded', 'Via', 'X-Forwarded-For', 'X-Forwarded-Host', 'X-Forwarded-Proto', 'X-Real-IP'];

    public function maySeeDetails(Request $request): bool
    {
        return $this->isLocal($request) || $this->hasToken($request);
    }

    private function isLocal(Request $request): bool
    {
        foreach (self::PROXY_HEADERS as $header) {
            if ($request->headers->has($header)) {
                return false;
            }
        }

        return IpUtils::checkIp((string) $request->server->get('REMOTE_ADDR'), self::LOOPBACK);
    }

    private function hasToken(Request $request): bool
    {
        $token = (string) config('monitor.health.token');

        return $token !== '' && hash_equals($token, (string) $request->bearerToken());
    }
}
