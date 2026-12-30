<?php

declare(strict_types=1);

use App\Http\Api\Support\FailureAnswer;
use App\Http\Middleware\EndDisabledAccount;
use App\Http\Middleware\RequireAdministrator;
use App\Http\Middleware\RequireRole;
use App\Http\Middleware\RequireSecondFactor;
use App\Http\Middleware\ResolveWorkspace;
use App\Http\Middleware\SecureHeaders;
use App\Http\Middleware\UseRequestLocale;
use App\Modules\System\Http\ApplySystemSettings;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append([ApplySystemSettings::class, SecureHeaders::class]);
        $middleware->authenticateSessions();
        $middleware->web(append: [EndDisabledAccount::class, UseRequestLocale::class, RequireSecondFactor::class]);
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/');
        $middleware->alias(['workspace' => ResolveWorkspace::class, 'role' => RequireRole::class, 'administrator' => RequireAdministrator::class]);
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: EndDisabledAccount::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveWorkspace::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->respond(
            fn (Response $response, Throwable $exception, Request $request): Response => FailureAnswer::translate($response, $request),
        );
    })->create();
