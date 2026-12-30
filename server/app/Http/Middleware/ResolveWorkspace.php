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
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Swaps every route parameter for a record that the signed in member may see. Unknown and forbidden answer alike.
 */
final class ResolveWorkspace
{
    private const int LONGEST_ID = 18;

    /** No record of its own. The controller looks for it among the sessions of the member in the same path. */
    private const string SESSION = 'session';

    private const int SEEN_PRECISION_MINUTES = 5;

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $membership = Membership::query()
            ->with('workspace')
            ->where('user_id', $request->user()->getKey())
            ->active()
            ->whereRelation('workspace', 'slug', (string) $route->parameter('workspace'))
            ->first();
        abort_if($membership === null, 404);

        $access = Access::grant($request, $membership);
        $this->rememberVisit($membership);

        foreach ($route->parameters() as $name => $value) {
            if ($name === self::SESSION) {
                abort_unless(preg_match('/^[0-9a-f]{32}$/D', (string) $value) === 1, 404);

                continue;
            }

            $record = $name === 'workspace' ? $access->workspace : $this->find($name, (string) $value, $access);
            abort_if($record === null, 404);
            $route->setParameter($name, $record);
        }

        return $next($request);
    }

    private function rememberVisit(Membership $membership): void
    {
        $threshold = CarbonImmutable::now()->subMinutes(self::SEEN_PRECISION_MINUTES);

        if ($membership->last_seen_at === null || $membership->last_seen_at->isBefore($threshold)) {
            DB::table('memberships')->where('id', $membership->id)->update(['last_seen_at' => CarbonImmutable::now()]);
        }
    }

    private function find(string $name, string $value, Access $access): ?Model
    {
        if ($name === 'project') {
            return $access->projects()->where('slug', $value)->first();
        }

        if (! ctype_digit($value) || strlen($value) > self::LONGEST_ID) {
            return null;
        }

        return $this->visibleRecords($name, $access)->whereKey((int) $value)->first();
    }

    /** @return Builder<covariant Model> */
    private function visibleRecords(string $name, Access $access): Builder
    {
        return match ($name) {
            'channel' => Channel::query()->where('workspace_id', $access->workspace->id),
            'export' => Export::query()->where('workspace_id', $access->workspace->id),
            'membership' => Membership::query()->where('workspace_id', $access->workspace->id)->with('user'),
            'environment' => $access->within(Environment::query()->with('project'), 'project'),
            'check' => $access->within(Check::query()->with('environment'), 'environment.project'),
            'event' => $access->within(Event::query()->with('environment'), 'environment.project'),
            'problem' => $access->within(Problem::query()->with('environment.project'), 'environment.project'),
            'service' => $access->within(Service::query()->with('environment.project'), 'environment.project'),
            default => throw new LogicException("Route parameter {$name} has no owner check"),
        };
    }
}
