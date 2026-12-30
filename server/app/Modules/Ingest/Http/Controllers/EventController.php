<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Http\Controllers;

use App\Core\Contracts\Source;
use App\Core\ModuleRegistry;
use App\Modules\Ingest\Http\Middleware\AuthenticateMachine;
use App\Modules\Ingest\Http\Middleware\DecodeBody;
use App\Modules\Ingest\Recording\EventRecorder;
use App\Modules\Ingest\Sources\JsonEventSource;
use App\Modules\Ingest\Storage\IntakeTransaction;
use App\Modules\Ingest\Storage\Receipts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final readonly class EventController
{
    private const string KEY_HEADER = 'Idempotency-Key';

    public function __construct(
        private ModuleRegistry $modules,
        private EventRecorder $events,
        private IntakeTransaction $transaction,
        private Receipts $receipts,
    ) {}

    /**
     * Equal events are ordinary, so only a sender that names its batch with a key has a repeat recognised.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $environment = AuthenticateMachine::environment($request);
        $delivery = DecodeBody::body($request);

        if (! is_array($delivery['events'] ?? null)) {
            throw ValidationException::withMessages(['events' => 'The events field is required.']);
        }

        $source = $this->modules->get(Source::class, JsonEventSource::key());
        $key = (string) $request->header(self::KEY_HEADER);
        $accepted = $this->transaction->run(function () use ($environment, $delivery, $source, $key): int {
            if ($key !== '' && ! $this->receipts->add($environment, self::KEY_HEADER.$key)) {
                return 0;
            }

            return $this->events->record($environment, $source->read($environment, $delivery));
        });

        return new JsonResponse(['accepted' => $accepted], 202);
    }
}
