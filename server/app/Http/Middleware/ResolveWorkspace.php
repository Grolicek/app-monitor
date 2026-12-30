<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Api\Support\Access;
use App\Models\Channel;
use App\Models\Check;
use App\Models\Environment;
use App\Models\Event;
use App\Models\Export;
use App\Models\Membership;
use App\Models\Problem;
use App\Models\Service;
use App\Models\Workspace;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Swaps every route parameter for a record that is proven to belong to the workspace of the signed in member.
 */
final class ResolveWorkspace
{
    private const int LONGEST_ID = 18;

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $membership = Membership::query()
            ->with('workspace')
            ->where('user_id', $request->user()->getKey())
            ->whereNull('invited_at')
            ->whereRelation('workspace', 'slug', (string) $route->parameter('workspace'))
            ->first();
        abort_if($membership === null, 404);

        Access::grant($request, $membership);

        foreach ($route->parameters() as $name => $value) {
            $record = $name === 'workspace' ? $membership->workspace : $this->find($name, (string) $value, $membership->workspace);
            abort_if($record === null, 404);
            $route->setParameter($name, $record);
        }

        return $next($request);
    }

    private function find(string $name, string $value, Workspace $workspace): ?Model
    {
        if ($name === 'project') {
            return $workspace->projects()->where('slug', $value)->first();
        }

        if (! ctype_digit($value) || strlen($value) > self::LONGEST_ID) {
            return null;
        }

        return $this->ownedRecords($name, $workspace)->whereKey((int) $value)->first();
    }

    /** @return Builder<covariant Model> */
    private function ownedRecords(string $name, Workspace $workspace): Builder
    {
        return match ($name) {
            'channel' => Channel::query()->where('workspace_id', $workspace->id),
            'export' => Export::query()->where('workspace_id', $workspace->id),
            'membership' => Membership::query()->where('workspace_id', $workspace->id)->with('user'),
            'environment' => Environment::query()->with('project')->whereRelation('project', 'workspace_id', $workspace->id),
            'check' => Check::query()->with('environment')->whereRelation('environment.project', 'workspace_id', $workspace->id),
            'event' => Event::query()->with('environment')->whereRelation('environment.project', 'workspace_id', $workspace->id),
            'problem' => Problem::query()->with('environment.project')->whereRelation('environment.project', 'workspace_id', $workspace->id),
            'service' => Service::query()->with('environment.project')->whereRelation('environment.project', 'workspace_id', $workspace->id),
            default => throw new LogicException("Route parameter {$name} has no owner check"),
        };
    }
}
