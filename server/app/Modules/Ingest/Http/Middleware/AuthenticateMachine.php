<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Http\Middleware;

use App\Models\Environment;
use App\Modules\Ingest\Http\IntakeRefused;
use App\Modules\Ingest\Security\EnvironmentDirectory;
use App\Modules\Ingest\Security\SessionToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class AuthenticateMachine
{
    private const string ATTRIBUTE = 'machine.environment';

    public function __construct(private EnvironmentDirectory $environments, private SessionToken $sessions) {}

    public static function environment(Request $request): Environment
    {
        $environment = $request->attributes->get(self::ATTRIBUTE);

        return $environment instanceof Environment ? $environment : throw IntakeRefused::invalidToken();
    }

    public function handle(Request $request, Closure $next, string $credential = 'token'): Response
    {
        $token = (string) $request->bearerToken();
        $environment = $credential === 'session' ? $this->sessions->resolve($token) : null;
        $environment ??= $token === '' ? null : $this->environments->byToken($token);

        if ($environment === null) {
            throw $credential === 'session' ? IntakeRefused::expiredSession() : IntakeRefused::invalidToken();
        }

        $request->attributes->set(self::ATTRIBUTE, $environment);

        return $next($request);
    }
}
