<?php

declare(strict_types=1);

namespace App\Modules\System\Http;

use App\Http\Api\Support\Answer;
use App\Modules\System\Status\SystemStatus;
use Illuminate\Http\JsonResponse;

final class StatusController
{
    public function __invoke(SystemStatus $status): JsonResponse
    {
        return Answer::record($status->report());
    }
}
