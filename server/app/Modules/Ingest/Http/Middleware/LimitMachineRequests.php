<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Http\Middleware;

use App\Modules\Ingest\Http\IntakeRefused;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class LimitMachineRequests
{
    public function __construct(private RateLimiter $limiter) {}

    /**
     * Signing in has a counter of its own, so an environment over its limit can still ask when to continue.
     */
    public function handle(Request $request, Closure $next, string $counter = 'data'): Response
    {
        $key = "ingest.{$counter}.".AuthenticateMachine::environment($request)->id;
        $requests = $this->limiter->increment($key, 60);

        if ($requests > (int) config('monitor.ingest.requests_per_minute')) {
            throw IntakeRefused::tooManyRequests($this->limiter->availableIn($key));
        }

        return $next($request);
    }
}
