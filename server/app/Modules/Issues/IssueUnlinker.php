<?php

declare(strict_types=1);

namespace App\Modules\Issues;

use App\Core\Enums\ProblemActivityType;
use App\Models\IssueConnection;
use App\Models\ProblemActivity;
use App\Models\ProblemIssue;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Support\Facades\DB;

/** Takes issues away from their problems when a connection leaves the place that holds them. */
final readonly class IssueUnlinker
{
    public function __construct(private Factory $auth) {}

    /**
     * The history of every problem keeps the link.
     */
    public function unlinkAll(IssueConnection $connection): void
    {
        DB::transaction(function () use ($connection): void {
            $links = ProblemIssue::query()
                ->where('issue_connection_id', $connection->id)
                ->selectRaw("problem_id, ?::bigint, ?, jsonb_build_object('externalId', external_id, 'url', url), ?::timestamptz", [
                    $this->auth->guard()->id(),
                    ProblemActivityType::IssueUnlinked->value,
                    now()->toIso8601String(),
                ]);

            ProblemActivity::query()->insertUsing(['problem_id', 'user_id', 'type', 'data', 'created_at'], $links);
            ProblemIssue::query()->where('issue_connection_id', $connection->id)->delete();
        });
    }
}
