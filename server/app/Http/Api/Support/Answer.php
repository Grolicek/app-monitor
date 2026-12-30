<?php

declare(strict_types=1);

namespace App\Http\Api\Support;

use Illuminate\Http\JsonResponse;

final class Answer
{
    /** @param  array<string, mixed>|null  $record */
    public static function record(?array $record, int $status = 200): JsonResponse
    {
        return new JsonResponse(['data' => $record], $status);
    }

    /**
     * @param  iterable<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $meta
     */
    public static function list(iterable $rows, ?string $nextCursor = null, array $meta = []): JsonResponse
    {
        $data = is_array($rows) ? array_values($rows) : iterator_to_array($rows, false);

        return new JsonResponse(['data' => $data, 'meta' => ['nextCursor' => $nextCursor, ...$meta]]);
    }

    public static function none(): JsonResponse
    {
        return new JsonResponse(null, 204);
    }
}
