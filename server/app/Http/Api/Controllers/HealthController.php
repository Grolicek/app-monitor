<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Http\Api\Support\Answer;
use App\Http\Api\Support\Format;
use App\Models\Workspace;
use App\Modules\SelfCheck\Finding;
use App\Modules\SelfCheck\SelfCheck;
use Illuminate\Http\JsonResponse;

final class HealthController
{
    public function __invoke(Workspace $workspace, SelfCheck $selfCheck): JsonResponse
    {
        return Answer::record([
            'findings' => array_map(fn (Finding $finding): array => [
                'key' => $finding->key,
                'since' => Format::time($finding->since),
            ], $selfCheck->findings($workspace)),
        ]);
    }
}
