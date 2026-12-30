<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Recording;

use App\Core\Events\ReleaseDeployed;
use App\Models\Environment;
use App\Models\Release;
use App\Modules\Ingest\Security\EnvironmentDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;

final readonly class ReleaseRecorder
{
    public function __construct(private Dispatcher $events, private EnvironmentDirectory $environments) {}

    /**
     * Record an announced deployment. The same version again only counts as a deployment when another one ran between.
     */
    public function announce(Environment $environment, Deployment $deployment): Release
    {
        $isDeployed = false;

        $release = DB::transaction(function () use ($environment, $deployment, &$isDeployed): Release {
            $currentVersion = Environment::query()->whereKey($environment->id)->lockForUpdate()->value('current_release');
            $release = $this->find($environment, $deployment->version) ?? $this->create($environment, $deployment);
            $isDeployed = $release->wasRecentlyCreated
                || ($currentVersion !== $deployment->version && $deployment->deployedAt->isAfter($release->deployed_at));

            $details = array_filter([
                'reference' => $deployment->reference,
                'name' => $deployment->name,
                'url' => $deployment->url,
            ]);

            $release->fill($isDeployed ? [...$details, 'deployed_at' => $deployment->deployedAt] : $details)->save();

            if ($isDeployed) {
                $this->makeCurrent($environment, $release);
            }

            return $release;
        });

        $this->publish($environment, $release, $isDeployed);

        return $release;
    }

    /**
     * Notice versions that appear in records without an announcement. A known version changes nothing, because servers
     * of one application switch to a new release one after another.
     *
     * @param  array<string, CarbonImmutable>  $versions  First moment of each version, oldest first.
     */
    public function notice(Environment $environment, array $versions): void
    {
        unset($versions[(string) $environment->current_release]);

        if ($versions === []) {
            return;
        }

        $known = $environment->releases()->whereIn('version', array_map(strval(...), array_keys($versions)))->pluck('version')->all();

        foreach ($versions as $version => $firstSeenAt) {
            if (in_array((string) $version, $known, true)) {
                continue;
            }

            if ($this->isFlooded($environment)) {
                return;
            }

            $this->announce($environment, new Deployment((string) $version, $firstSeenAt));
        }
    }

    private function isFlooded(Environment $environment): bool
    {
        $created = $environment->releases()->where('created_at', '>', CarbonImmutable::now()->subHour())->count();

        return $created >= Ceiling::ReleasesPerHour->value;
    }

    private function find(Environment $environment, string $version): ?Release
    {
        return $environment->releases()->where('version', $version)->first();
    }

    private function create(Environment $environment, Deployment $deployment): Release
    {
        return $environment->releases()->create([
            'version' => $deployment->version,
            'deployed_at' => $deployment->deployedAt,
        ]);
    }

    private function makeCurrent(Environment $environment, Release $release): void
    {
        $isNewest = $environment->releases()->where('deployed_at', '>', $release->deployed_at)->doesntExist();

        if (! $isNewest) {
            return;
        }

        $quietMinutes = (int) config('monitor.notifications.quiet_minutes_after_release');
        $quietUntil = $release->deployed_at->addMinutes($quietMinutes)->toIso8601String();

        DB::update(
            'update environments set current_release = ?, quiet_until = greatest(quiet_until, cast(? as timestamptz)), updated_at = now() where id = ?',
            [$release->version, $quietUntil, $environment->id],
        );
    }

    private function publish(Environment $environment, Release $release, bool $isDeployed): void
    {
        if (! $isDeployed) {
            return;
        }

        $this->environments->forget($environment);
        $this->events->dispatch(new ReleaseDeployed($release));
    }
}
