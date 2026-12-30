<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Http\Middleware;

use App\Models\Environment;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Notes when an environment was last heard, at most once in ten seconds so busy environments do not rewrite one row.
 */
final readonly class RememberContact
{
    private const int PRECISION_SECONDS = 10;

    public function handle(Request $request, Closure $next): Response
    {
        $environment = AuthenticateMachine::environment($request);
        $now = CarbonImmutable::now();
        $threshold = $now->subSeconds(self::PRECISION_SECONDS);

        if ($environment->last_event_at === null || $environment->last_event_at->isBefore($threshold)) {
            $this->touch($environment, $now, $threshold);
        }

        return $next($request);
    }

    private function touch(Environment $environment, CarbonImmutable $now, CarbonImmutable $threshold): void
    {
        DB::update(
            'update environments set last_event_at = ? where id = ? and (last_event_at is null or last_event_at < ?)',
            [$now->toIso8601String(), $environment->id, $threshold->toIso8601String()],
        );
    }
}
