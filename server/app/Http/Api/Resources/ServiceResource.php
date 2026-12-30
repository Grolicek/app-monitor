<?php

declare(strict_types=1);

namespace App\Http\Api\Resources;

use App\Core\Enums\ServiceStatus;
use App\Http\Api\Support\Format;
use App\Models\Service;

final class ServiceResource
{
    /** @return array<string, mixed> */
    public static function make(Service $service): array
    {
        return [
            'id' => $service->id,
            'name' => $service->name,
            'slug' => $service->slug,
            'kind' => $service->kind,
            'status' => $service->status->value,
            'statusSince' => Format::time($service->status_since),
            'lastSeenAt' => Format::time($service->last_seen_at),
            'expectedEverySeconds' => $service->expected_every_seconds,
            'release' => $service->release,
            'quietUntil' => Format::time($service->quiet_until),
            'dependsOn' => array_values($service->dependencies->pluck('id')->all()),
            'health' => array_values(array_map(self::component(...), array_filter($service->health ?? [], is_array(...)))),
        ];
    }

    /**
     * @param  array<string, mixed>  $component
     * @return array<string, string|null>
     */
    private static function component(array $component): array
    {
        $status = ServiceStatus::tryFrom((string) ($component['status'] ?? '')) ?? ServiceStatus::Unknown;

        return [
            'name' => (string) ($component['name'] ?? ''),
            'status' => $status->value,
            'value' => isset($component['value']) ? (string) $component['value'] : null,
            'output' => isset($component['output']) ? (string) $component['output'] : null,
        ];
    }
}
