<?php

declare(strict_types=1);

namespace App\Modules\Live\Http;

use App\Modules\Live\Hub;
use App\Modules\Live\LiveTokens;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Opens the stream of the signed in person for a few minutes.
 */
final readonly class LiveTicketController
{
    public const string COOKIE = 'monitor_live';

    public const string HUB_PATH = '/.well-known/mercure';

    private const int RENEW_AFTER_SECONDS = 120;

    public function __construct(private Hub $hub, private LiveTokens $tokens) {}

    public function __invoke(Request $request): JsonResponse
    {
        $token = $this->hub->isConfigured() ? $this->tokens->forSubscriber($request->user()) : null;

        if ($token === null) {
            return new JsonResponse(['data' => null]);
        }

        $answer = new JsonResponse(['data' => [
            'url' => self::HUB_PATH.'?match=*',
            'renewAfterSeconds' => self::RENEW_AFTER_SECONDS,
        ]]);

        $answer->headers->setCookie(Cookie::create(
            name: self::COOKIE,
            value: $token,
            expire: now()->addSeconds(LiveTokens::SUBSCRIBER_SECONDS),
            path: self::HUB_PATH,
            secure: $request->isSecure() || config('session.secure') === true,
            httpOnly: true,
            sameSite: Cookie::SAMESITE_STRICT,
        ));

        return $answer;
    }
}
