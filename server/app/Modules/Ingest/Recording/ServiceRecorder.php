<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Recording;

use App\Core\Enums\ServiceStatus;
use App\Models\Environment;
use App\Models\Service;
use App\Modules\Ingest\Storage\GroupHash;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ServiceRecorder
{
    private const int MAXIMUM_SLUG_LENGTH = 255;

    public function record(Environment $environment, ServiceReport $report): Service
    {
        return DB::transaction(function () use ($environment, $report): Service {
            $service = $this->findOrCreate($environment, $report->service);
            $now = CarbonImmutable::now();
            $status = $report->status ?? $this->statusOfPlainHeartbeat($service);

            if ($service->status !== $status) {
                $service->status = $status;
                $service->status_since = $now;
            }

            if ($report->didAnswer) {
                $service->last_seen_at = $now;
            }

            if ($report->health !== null) {
                $service->health = $report->health;
            } elseif (! $this->hasHealthReport($service)) {
                $service->health = null;
            }

            $service->fill(array_filter([
                'kind' => $report->kind,
                'release' => $report->release,
                'expected_every_seconds' => $report->expectedEverySeconds,
            ]));
            $service->save();

            return $service;
        });
    }

    /**
     * A heartbeat without a status proves that a service is alive and leaves the verdict of its health report alone.
     */
    private function statusOfPlainHeartbeat(Service $service): ServiceStatus
    {
        $hasVerdict = in_array($service->status, [ServiceStatus::Warning, ServiceStatus::Critical], true);

        return $hasVerdict && $this->hasHealthReport($service) ? $service->status : ServiceStatus::Ok;
    }

    private function hasHealthReport(Service $service): bool
    {
        foreach ($service->health ?? [] as $entry) {
            if (($entry['name'] ?? null) !== HeartbeatReader::ENTRY) {
                return true;
            }
        }

        return false;
    }

    private function findOrCreate(Environment $environment, string $name): Service
    {
        $slug = Str::slug($name);
        $slug = $slug === '' || strlen($slug) > self::MAXIMUM_SLUG_LENGTH ? GroupHash::of($name) : $slug;
        $service = $this->locked($environment, $slug);

        if ($service !== null) {
            return $service;
        }

        if ($environment->services()->count() >= Ceiling::Services->value) {
            throw ValidationException::withMessages(['service' => 'This environment cannot have more services.']);
        }

        $now = CarbonImmutable::now();

        Service::query()->insertOrIgnore([
            'environment_id' => $environment->id,
            'name' => $name,
            'slug' => $slug,
            'status' => ServiceStatus::Unknown->value,
            'status_since' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $environment->services()->where('slug', $slug)->lockForUpdate()->firstOrFail();
    }

    private function locked(Environment $environment, string $slug): ?Service
    {
        return $environment->services()->where('slug', $slug)->lockForUpdate()->first();
    }
}
