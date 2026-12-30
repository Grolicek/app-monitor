<?php

declare(strict_types=1);

namespace App\Http\Api\Queries;

use App\Core\Enums\ServiceStatus;
use App\Http\Api\Resources\PlaceResource;
use App\Http\Api\Resources\ProblemResource;
use App\Http\Api\Support\Access;
use App\Http\Api\Support\Format;
use App\Models\Environment;
use App\Models\Release;
use App\Models\Workspace;
use Illuminate\Contracts\Cache\Repository;

final readonly class WorkspaceOverview
{
    private const string CACHE_PREFIX = 'api:overview:';

    private const int CACHE_SECONDS = 1;

    private const int SHOWN_PROBLEMS = 10;

    private const int SHOWN_RELEASES = 5;

    private const array URGENCY = ['critical', 'warning', 'silent', 'unknown', 'ok'];

    private const array STATUS_ORDER = ['critical', 'warning', 'silent', 'ok', 'unknown'];

    public function __construct(
        private Repository $cache,
        private EnvironmentSummaries $summaries,
        private ProblemsQuery $problems,
    ) {}

    /** @return array<string, mixed> */
    public function read(Access $access): array
    {
        return $this->cache->remember(
            self::CACHE_PREFIX.$access->key(),
            self::CACHE_SECONDS,
            fn (): array => $this->build($access),
        );
    }

    /**
     * Forgets the answer for everybody who sees all projects and for the given member. Others wait for its short life.
     */
    public function forget(Workspace $workspace, ?Access $access = null): void
    {
        $this->cache->forget(self::CACHE_PREFIX.Access::keyOfEverything($workspace));

        if ($access !== null) {
            $this->cache->forget(self::CACHE_PREFIX.$access->key());
        }
    }

    /** @return array<string, mixed> */
    private function build(Access $access): array
    {
        $environments = $this->summaries->for($access->within(Environment::query()->with('project'), 'project')
            ->get()
            ->toBase());

        usort($environments, $this->compare(...));

        $openProblems = array_column($environments, 'openProblems');
        $serviceStatuses = array_column(array_merge([], ...array_column($environments, 'services')), 'status');

        return [
            'status' => $this->status(array_column($environments, 'status')),
            'counts' => [
                'critical' => array_sum(array_column($openProblems, 'critical')),
                'warning' => array_sum(array_column($openProblems, 'warning')),
                'environments' => count($environments),
                'services' => count($serviceStatuses),
                'silentServices' => count(array_keys($serviceStatuses, ServiceStatus::Silent->value, true)),
            ],
            'problems' => array_map(ProblemResource::summary(...), $this->problems->mostUrgent($access, self::SHOWN_PROBLEMS)),
            'environments' => $environments,
            'releases' => $this->releases($access),
        ];
    }

    /** @param  list<string>  $statuses */
    private function status(array $statuses): string
    {
        foreach (self::STATUS_ORDER as $status) {
            if (in_array($status, $statuses, true)) {
                return $status;
            }
        }

        return ServiceStatus::Unknown->value;
    }

    /**
     * @param  array<string, mixed>  $first
     * @param  array<string, mixed>  $second
     */
    private function compare(array $first, array $second): int
    {
        return $this->sortKey($first) <=> $this->sortKey($second);
    }

    /**
     * @param  array<string, mixed>  $environment
     * @return list<mixed>
     */
    private function sortKey(array $environment): array
    {
        return [
            array_search($environment['status'], self::URGENCY, true),
            ! $environment['isProduction'],
            mb_strtolower($environment['projectName']),
            $environment['environmentName'],
            $environment['environmentId'],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function releases(Access $access): array
    {
        $releases = $access->within(Release::query()->with('environment.project'), 'environment.project')
            ->orderByDesc('deployed_at')
            ->orderByDesc('id')
            ->limit(self::SHOWN_RELEASES)
            ->get();

        return array_values($releases->map(fn (Release $release): array => [
            'version' => $release->version,
            'place' => PlaceResource::of($release->environment),
            'deployedAt' => Format::time($release->deployed_at),
        ])->all());
    }
}
