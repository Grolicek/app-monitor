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
use App\Modules\Ingest\Storage\IntakeTransaction;
use App\Modules\Ingest\Storage\Receipts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final readonly class NightwatchController
{
    public function __construct(
        private ModuleRegistry $modules,
        private EventRecorder $events,
        private MonitorRecords $monitorRecords,
        private IntakeTransaction $transaction,
        private Receipts $receipts,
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

        if ($delivery['records'] === []) {
            return new JsonResponse(['accepted' => 0], 202);
        }

        $source = $this->modules->get(Source::class, NightwatchSource::key());
        $accepted = $this->transaction->run(function () use ($request, $environment, $delivery, $source): int {
            if (! $this->receipts->add($environment, (string) $request->getContent())) {
                return 0;
            }

            return $this->events->record($environment, $source->read($environment, $delivery))
                + $this->monitorRecords->apply($environment, $delivery);
        });

        return new JsonResponse(['accepted' => $accepted], 202);
    }
}
