<?php

declare(strict_types=1);

namespace App\Http\Api\Queries;

use App\Http\Api\Resources\ServiceResource;
use App\Http\Api\Support\Format;
use App\Models\Environment;
use App\Models\Service;
use Illuminate\Database\Eloquent\Relations\Relation;

final readonly class EnvironmentDetails
{
    public function __construct(private EnvironmentSummaries $summaries) {}

    /** @return array<string, mixed> */
    public function read(Environment $environment): array
    {
        $services = $environment->services()->with(['dependencies' => fn (Relation $services) => $services
            ->select('services.id')->where('services.environment_id', $environment->id)])->orderBy('name')->get();

        return [
            ...$this->summaries->for(collect([$environment]))[0],
            'tokenHint' => $environment->token_hint,
            'quietUntil' => Format::time($environment->quiet_until),
            'limits' => (object) $environment->limits,
            'defaultLimits' => config('monitor.limits'),
            'serviceList' => array_values($services->map(fn (Service $service): array => ServiceResource::make($service))->all()),
        ];
    }
}
