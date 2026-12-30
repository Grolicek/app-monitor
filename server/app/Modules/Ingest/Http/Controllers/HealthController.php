<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Http\Controllers;

use App\Modules\Ingest\Http\Middleware\AuthenticateMachine;
use App\Modules\Ingest\Http\Middleware\DecodeBody;
use App\Modules\Ingest\Reading\Fields;
use App\Modules\Ingest\Recording\HealthReportReader;
use App\Modules\Ingest\Recording\ServiceRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class HealthController
{
    public function __construct(private HealthReportReader $reader, private ServiceRecorder $services) {}

    public function __invoke(Request $request): JsonResponse
    {
        $report = $this->reader->read(new Fields(DecodeBody::body($request)));
        $this->services->record(AuthenticateMachine::environment($request), $report);

        return new JsonResponse(['accepted' => 1], 202);
    }
}
