<?php

declare(strict_types=1);

namespace Monitor\Laravel\Reactions;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Monitor\Laravel\Settings;
use Throwable;

final readonly class WebhookController
{
    private const int MAXIMUM_BYTES = 262_144;

    public function __construct(
        private Settings $settings,
        private Cache $cache,
        private Dispatcher $events,
    ) {}

    public function __invoke(Request $request): Response
    {
        if ((int) $request->headers->get('Content-Length', '0') > self::MAXIMUM_BYTES || strlen($request->getContent()) > self::MAXIMUM_BYTES) {
            return new Response(status: 413);
        }

        if (! (new Signature($this->settings->webhookSecret))->matches($request)) {
            return new Response(status: 403);
        }

        $key = $this->replayKey($request);

        $event = Notice::read($request->getContent());
        $isRepeated = ! $this->cache->add($key, true, 2 * Signature::TOLERANCE_SECONDS);

        if ($event === null || $isRepeated) {
            return new Response(status: 204);
        }

        try {
            $this->events->dispatch($event);
        } catch (Throwable $exception) {
            $this->cache->forget($key);

            throw $exception;
        }

        return new Response(status: 204);
    }

    private function replayKey(Request $request): string
    {
        return 'monitor:webhook:'.hash('sha256', $request->headers->get('X-Monitor-Timestamp').'.'.$request->getContent());
    }
}
