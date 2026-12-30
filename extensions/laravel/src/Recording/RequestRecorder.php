<?php

declare(strict_types=1);

namespace Monitor\Laravel\Recording;

use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class RequestRecorder
{
    private const float LONGEST_START_SECONDS = 60.0;

    private ?float $answeredAt = null;

    public function __construct(
        private readonly Recorder $recorder,
        private readonly bool $isEnabled,
    ) {}

    public function answered(): void
    {
        $this->answeredAt = microtime(true);
    }

    public function __invoke(DateTimeInterface $handledAt, Request $request, Response $response): void
    {
        try {
            if ($this->isEnabled) {
                $this->record($handledAt, $request, $response);
            }
        } catch (Throwable) {
        } finally {
            $this->answeredAt = null;
            $this->recorder->finish();
            memory_reset_peak_usage();
        }
    }

    private function record(DateTimeInterface $handledAt, Request $request, Response $response): void
    {
        $route = $request->route();
        $route = $route instanceof Route ? $route : null;
        $path = $route === null ? '' : '/'.ltrim($route->uri(), '/');

        if ($this->recorder->ignores($path === '' ? $request->getPathInfo() : $path)) {
            return;
        }

        $methods = $route?->methods() ?? [];
        sort($methods);
        $domain = $route?->getDomain() ?? '';
        $execution = $this->recorder->execution();
        $startedAt = $this->startedAt($handledAt, $request);
        $content = $response->getContent();

        $this->recorder->recordExecution('request', $startedAt, implode('|', $methods).",{$domain},{$path}", [
            'user' => CurrentUser::id(),
            'method' => $request->getMethod(),
            'url' => $request->getSchemeAndHttpHost().SafePath::of($request),
            'route_name' => $route?->getName() ?? '',
            'route_methods' => $methods,
            'route_domain' => $domain,
            'route_path' => $path,
            'route_action' => $route?->getActionName() ?? '',
            'duration' => (int) round((($this->answeredAt ?? microtime(true)) - $startedAt) * 1_000_000),
            'status_code' => $response->getStatusCode(),
            'request_size' => (int) $request->headers->get('content-length', '0'),
            'response_size' => is_string($content) ? strlen($content) : (int) $response->headers->get('content-length', '0'),
            'exceptions' => $execution->exceptions,
            'peak_memory_usage' => memory_get_peak_usage(true),
            'exception_preview' => $execution->exceptionMessage,
        ]);
    }

    /**
     * The server knows the start of the request before the framework was loaded.
     */
    private function startedAt(DateTimeInterface $handledAt, Request $request): float
    {
        $handledAt = (float) $handledAt->format('U.u');
        $receivedAt = (float) $request->server->get('REQUEST_TIME_FLOAT', 0);
        $isPlausible = $receivedAt <= $handledAt && $handledAt - $receivedAt < self::LONGEST_START_SECONDS;

        return $isPlausible ? $receivedAt : $handledAt;
    }
}
