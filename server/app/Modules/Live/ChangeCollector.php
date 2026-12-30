<?php

declare(strict_types=1);

namespace App\Modules\Live;

use App\Core\Enums\ChangedPart;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Turns committed changes into signals. A web request gathers them until its answer has left, every other process
 * speaks right after the commit because its work can take long.
 */
final class ChangeCollector
{
    private const string ENVIRONMENT = 'environment';

    private const string PROBLEM = 'problem';

    private const string WORKSPACE = 'workspace';

    /** @var array<string, array<int, array<string, true>>> */
    private array $changes = [];

    /** @var array<int, int> */
    private array $workspaces = [];

    public function __construct(
        private readonly Hub $hub,
        private readonly PublishWindow $window,
        private readonly bool $speaksAtOnce,
    ) {}

    public function environment(int $id, ChangedPart $part): void
    {
        $this->note(self::ENVIRONMENT, $id, $part);
    }

    public function problem(int $id): void
    {
        $this->note(self::PROBLEM, $id, ChangedPart::Problems);
    }

    public function workspace(int $id): void
    {
        $this->note(self::WORKSPACE, $id, ChangedPart::Settings);
    }

    public function flush(): void
    {
        $changes = $this->changes;
        $this->changes = [];

        if ($changes === [] || ! $this->hub->isReady()) {
            return;
        }

        rescue(function () use ($changes): void {
            foreach ($this->environmentsOf($changes) as $id => $parts) {
                $this->speak(self::ENVIRONMENT, $id, $parts, fn (): ?int => $this->workspaceOf($id));
            }

            foreach ($changes[self::WORKSPACE] ?? [] as $id => $parts) {
                $this->speak(self::WORKSPACE, $id, $parts, static fn (): int => $id);
            }
        });
    }

    private function note(string $kind, int $id, ChangedPart $part): void
    {
        if (! $this->hub->isConfigured()) {
            return;
        }

        DB::afterCommit(function () use ($kind, $id, $part): void {
            $this->changes[$kind][$id][$part->value] = true;

            if ($this->speaksAtOnce) {
                $this->flush();
            }
        });
    }

    /**
     * @param  array<string, true>  $parts
     * @param  Closure(): ?int  $workspace
     */
    private function speak(string $kind, int $id, array $parts, Closure $workspace): void
    {
        $place = "{$kind}-{$id}";
        $free = $this->window->claim($place, array_keys($parts));
        $workspaceId = $free === [] ? null : $workspace();

        if ($workspaceId === null) {
            return;
        }

        $message = json_encode([
            'workspace' => $workspaceId,
            'environment' => $kind === self::ENVIRONMENT ? $id : null,
            'parts' => $free,
        ], JSON_THROW_ON_ERROR);

        if (! $this->hub->publish(LiveTokens::topic($workspaceId), $message)) {
            $this->window->release($place, $free);
        }
    }

    /**
     * @param  array<string, array<int, array<string, true>>>  $changes
     * @return array<int, array<string, true>>
     */
    private function environmentsOf(array $changes): array
    {
        $environments = $changes[self::ENVIRONMENT] ?? [];
        $problems = $changes[self::PROBLEM] ?? [];

        if ($problems !== []) {
            foreach (DB::table('problems')->whereIn('id', array_keys($problems))->distinct()->pluck('environment_id') as $id) {
                $environments[(int) $id][ChangedPart::Problems->value] = true;
            }
        }

        return $environments;
    }

    private function workspaceOf(int $environmentId): ?int
    {
        if (! isset($this->workspaces[$environmentId])) {
            $id = DB::table('environments')
                ->join('projects', 'projects.id', '=', 'environments.project_id')
                ->where('environments.id', $environmentId)
                ->value('projects.workspace_id');

            if ($id === null) {
                return null;
            }

            $this->workspaces[$environmentId] = (int) $id;
        }

        return $this->workspaces[$environmentId];
    }
}
