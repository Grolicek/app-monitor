<?php

declare(strict_types=1);

namespace Monitor\Laravel\Recording;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/**
 * The path of a request without its query and without secrets that travel as route parameters.
 */
final class SafePath
{
    private const string SECRET_NAME = '/token|secret|signature|password|hash|key|code/i';

    private const int LONGEST_PLAIN_VALUE = 40;

    public static function of(Request $request): string
    {
        $path = $request->getBaseUrl().$request->getPathInfo();
        $route = $request->route();

        if (! $route instanceof Route || ! $route->hasParameters()) {
            return $path;
        }

        foreach ($route->originalParameters() as $name => $value) {
            if (self::isSecret((string) $name, $value)) {
                $path = str_replace([(string) $value, rawurlencode((string) $value)], '*', $path);
            }
        }

        return $path;
    }

    private static function isSecret(string $name, mixed $value): bool
    {
        if (! is_string($value) || $value === '') {
            return false;
        }

        return strlen($value) > self::LONGEST_PLAIN_VALUE || preg_match(self::SECRET_NAME, $name) === 1;
    }
}
