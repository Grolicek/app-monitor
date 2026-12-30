<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

final class SecureHeaders
{
    private const int TRANSPORT_SECURITY_SECONDS = 31_536_000;

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);

        $response->headers->add([
            'Content-Security-Policy' => $this->policy($nonce),
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), geolocation=(), microphone=(), payment=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ]);

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age='.self::TRANSPORT_SECURITY_SECONDS);
        }

        if ($request->user() !== null && ! $response->headers->hasCacheControlDirective('no-store')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    private function policy(string $nonce): string
    {
        $development = $this->developmentServer();
        $style = $development === null ? "'nonce-{$nonce}'" : "'unsafe-inline'";
        $origins = $development === null ? '' : ' '.$development;
        $socket = $development === null ? '' : ' '.preg_replace('/^http/', 'ws', $development);

        return implode('; ', [
            "default-src 'none'",
            "script-src 'self' 'nonce-{$nonce}'{$origins}",
            "style-src 'self' {$style}{$origins}",
            "style-src-attr 'unsafe-inline'",
            "img-src 'self' data:{$origins}",
            "font-src 'self' data:{$origins}",
            "connect-src 'self'{$origins}{$socket}",
            "manifest-src 'self'",
            "worker-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "object-src 'none'",
        ]);
    }

    private function developmentServer(): ?string
    {
        if (! app()->isLocal() || ! Vite::isRunningHot()) {
            return null;
        }

        return rtrim(trim((string) file_get_contents(Vite::hotFile())), '/');
    }
}
