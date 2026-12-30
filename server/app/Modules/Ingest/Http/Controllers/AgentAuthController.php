<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Http\Controllers;

use App\Modules\Ingest\Http\Middleware\AuthenticateMachine;
use App\Modules\Ingest\Security\SessionToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class AgentAuthController
{
    private const int REFRESH_MARGIN_SECONDS = 600;

    public function __construct(private SessionToken $sessions) {}

    public function __invoke(Request $request): JsonResponse
    {
        $lifetime = (int) config('monitor.ingest.session_ttl_seconds');

        return new JsonResponse([
            'token' => $this->sessions->issue(AuthenticateMachine::environment($request), $lifetime),
            'expires_in' => $lifetime,
            'refresh_in' => max(60, $lifetime - self::REFRESH_MARGIN_SECONDS),
            'ingest_url' => rtrim((string) config('app.url'), '/').'/api/ingest/nightwatch',
        ]);
    }
}
