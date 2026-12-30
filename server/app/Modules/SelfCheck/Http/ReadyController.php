<?php

declare(strict_types=1);

namespace App\Modules\SelfCheck\Http;

use App\Modules\SelfCheck\DatabaseProbe;
use Illuminate\Http\JsonResponse;

/**
 * Tells a container platform whether this server can take requests.
 */
final class ReadyController
{
    public function __invoke(DatabaseProbe $database): JsonResponse
    {
        return HealthAnswer::make(['status' => $database->answerTime() === null ? HealthAnswer::FAIL : HealthAnswer::PASS]);
    }
}
