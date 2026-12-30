<?php

declare(strict_types=1);

namespace App\Http\Middleware;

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
    private const array LOCALES = ['en', 'sk'];

    public function __construct(private Application $app) {}

    public static function of(Request $request): string
    {
        $user = $request->user();

        if ($user instanceof User && in_array($user->locale, self::LOCALES, true)) {
            return $user->locale;
        }

        $locales = self::inOrderOfPreference();

        return $request->getPreferredLanguage($locales) ?? $locales[0];
    }

    /**
     * The first one counts when the browser asks for none of them.
     *
     * @return non-empty-list<string>
     */
    private static function inOrderOfPreference(): array
    {
        $default = config('monitor.defaults.locale');

        return in_array($default, self::LOCALES, true) ? [$default, ...array_values(array_diff(self::LOCALES, [$default]))] : self::LOCALES;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $this->app->setLocale(self::of($request));

        return $next($request);
    }
}
