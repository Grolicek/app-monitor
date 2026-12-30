<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Http\Controllers;

use App\Modules\Ingest\Http\Middleware\AuthenticateMachine;
use App\Modules\Ingest\Http\Middleware\DecodeBody;
use App\Modules\Ingest\Reading\Fields;
use App\Modules\Ingest\Recording\ScheduleRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class ScheduleController
{
    public function __construct(private ScheduleRecorder $recorder) {}

    public function __invoke(Request $request): JsonResponse
    {
        $fields = new Fields(DecodeBody::body($request));
        $accepted = $this->recorder->record(AuthenticateMachine::environment($request), $fields);

        return new JsonResponse(['accepted' => $accepted], 202);
    }
}
