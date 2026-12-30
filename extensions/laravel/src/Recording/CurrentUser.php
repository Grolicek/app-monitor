<?php

declare(strict_types=1);

namespace Monitor\Laravel\Recording;

use Illuminate\Container\Container;
use Throwable;

final class CurrentUser
{
    /**
     * The id of a user that is already loaded, so that nothing is queried for it.
     */
    public static function id(): string
    {
        try {
            $app = Container::getInstance();

            if (! $app->resolved('auth')) {
                return '';
            }

            $auth = $app->make('auth');

            if (! $auth->hasResolvedGuards()) {
                return '';
            }

            $guard = $auth->guard();

            return $guard->hasUser() ? (string) $guard->user()?->getAuthIdentifier() : '';
        } catch (Throwable) {
            return '';
        }
    }
}
