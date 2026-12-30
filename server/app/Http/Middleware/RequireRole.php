<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Enums\MemberRole;
use App\Http\Api\Support\Access;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireRole
{
    public function handle(Request $request, Closure $next, string $minimum): Response
    {
        $role = Access::of($request)->role;
        $isAllowed = $minimum === MemberRole::Owner->value ? $role->canManage() : $role->canAct();
        abort_unless($isAllowed, 403);

        return $next($request);
    }
}
