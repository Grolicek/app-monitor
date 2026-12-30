<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Languages;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers in the language of the signed in person, or in the one the browser asks for.
 */
final readonly class UseRequestLocale
{
    public function __construct(private Application $app) {}

    public static function of(Request $request): string
    {
        $user = $request->user();

        return $user instanceof User && Languages::has($user->locale)
            ? $user->locale
            : Languages::bestFor($request->getLanguages());
    }

    public function handle(Request $request, Closure $next): Response
    {
        $this->app->setLocale(self::of($request));

        return $next($request);
    }
}
