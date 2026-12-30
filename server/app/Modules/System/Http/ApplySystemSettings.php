<?php

declare(strict_types=1);

namespace App\Modules\System\Http;

use App\Modules\System\Settings\SystemSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs before the session starts, so its lifetime and every later reader see the saved values.
 */
final readonly class ApplySystemSettings
{
    /** A probe has to answer quickly while the database is away. */
    private const array PROBES = ['readyz', 'up'];

    public function __construct(private SystemSettings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is(...self::PROBES)) {
            $this->settings->start();
        }

        if ($request->isSecure() && config('session.secure') === null) {
            config(['session.secure' => true]);
        }

        return $next($request);
    }
}
