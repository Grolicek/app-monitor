<?php

declare(strict_types=1);

namespace App\Modules\SelfCheck\Http;

use Illuminate\Http\JsonResponse;

final class HealthAnswer
{
    public const string PASS = 'pass';

    public const string WARN = 'warn';

    public const string FAIL = 'fail';

    /**
     * @param  array{status: string, checks?: array<string, list<array<string, mixed>>>}  $report
     */
    public static function make(array $report): JsonResponse
    {
        return new JsonResponse($report, $report['status'] === self::FAIL ? 503 : 200, [
            'Content-Type' => 'application/health+json',
            'Cache-Control' => 'no-store',
        ]);
    }
}
