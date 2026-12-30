<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Http\Controllers;

use App\Core\Contracts\Source;
use App\Core\ModuleRegistry;
use App\Modules\Ingest\Http\Middleware\AuthenticateMachine;
use App\Modules\Ingest\Http\Middleware\DecodeBody;
use App\Modules\Ingest\Recording\EventRecorder;
use App\Modules\Ingest\Recording\MonitorRecords;
use App\Modules\Ingest\Sources\NightwatchSource;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

final readonly class NightwatchController
{
    private const int REPEAT_WINDOW_SECONDS = 600;

    public function __construct(
        private ModuleRegistry $modules,
        private EventRecorder $events,
        private MonitorRecords $monitorRecords,
        private Repository $cache,
    ) {}

    /**
     * A batch that an agent sends again after a lost answer is recognised by its content and stored only once.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $environment = AuthenticateMachine::environment($request);
        $delivery = DecodeBody::body($request);

        if (! is_array($delivery['records'] ?? null)) {
            throw ValidationException::withMessages(['records' => 'The records field is required.']);
        }

        $receipt = "ingest.batch.{$environment->id}.".hash('xxh128', (string) $request->getContent());

        if ($delivery['records'] === [] || ! $this->cache->add($receipt, 1, self::REPEAT_WINDOW_SECONDS)) {
            return new JsonResponse(['accepted' => 0], 202);
        }

        try {
            $source = $this->modules->get(Source::class, NightwatchSource::key());
            $accepted = $this->events->record($environment, $source->read($environment, $delivery));
            $accepted += $this->monitorRecords->apply($environment, $delivery);
        } catch (Throwable $exception) {
            $this->cache->forget($receipt);

            throw $exception;
        }

        return new JsonResponse(['accepted' => $accepted], 202);
    }
}
