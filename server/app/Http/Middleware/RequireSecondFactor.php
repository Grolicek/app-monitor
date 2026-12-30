<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Modules\Account\Support\TwoFactorPolicy;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps workspaces and the system closed until a person turns on the required second factor.
 */
final class RequireSecondFactor
{
    public const string CODE = 'two_factor_required';

    private const array CLOSED_PATHS = ['api/v1/workspaces', 'api/v1/workspaces/*', 'api/v1/system', 'api/v1/system/*'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->is(...self::CLOSED_PATHS) ? $request->user() : null;

        if ($user instanceof User && TwoFactorPolicy::isMissingFor($user)) {
            return new JsonResponse(['message' => __('Turn on the second factor to continue.'), 'code' => self::CODE], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
