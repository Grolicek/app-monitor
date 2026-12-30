<?php

declare(strict_types=1);

namespace App\Modules\Live;

use App\Core\Enums\ChangedPart;
use App\Models\Channel;
use App\Models\Check;
use App\Models\Environment;
use App\Models\Export;
use App\Models\IssueConnection;
use App\Models\Membership;
use App\Models\Problem;
use App\Models\ProblemActivity;
use App\Models\ProblemIssue;
use App\Models\Project;
use App\Models\Release;
use App\Models\ScheduledTask;
use App\Models\Service;
use App\Models\Workspace;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;

/**
 * Knows which record belongs to which part of the interface.
 */
final readonly class ModelChanges
{
    private const array OF_ENVIRONMENTS = [
        Problem::class => ChangedPart::Problems,
        Service::class => ChangedPart::Services,
        ScheduledTask::class => ChangedPart::Schedule,
        Check::class => ChangedPart::Checks,
        Release::class => ChangedPart::Releases,
    ];

    private const array OF_PROBLEMS = [ProblemActivity::class, ProblemIssue::class];

    private const array OF_WORKSPACES = [Project::class, Channel::class, Export::class, Membership::class];

    private const array OWN_NOTES = ['summary', 'summarized_at', 'updated_at'];

    public function __construct(private Application $app) {}

    public function listen(): void
    {
        foreach (self::OF_ENVIRONMENTS as $model => $part) {
            $this->on($model, fn (Model $record) => $this->changes()->environment((int) $record->getAttribute('environment_id'), $part));
        }

        foreach (self::OF_PROBLEMS as $model) {
            $this->on($model, fn (Model $record) => $this->changes()->problem((int) $record->getAttribute('problem_id')));
        }

        foreach (self::OF_WORKSPACES as $model) {
            $this->on($model, fn (Model $record) => $this->changes()->workspace((int) $record->getAttribute('workspace_id')));
        }

        $this->on(Environment::class, fn (Model $record) => $this->changes()->environment((int) $record->getKey(), ChangedPart::Settings));
        $this->on(Workspace::class, fn (Model $record) => $this->changes()->workspace((int) $record->getKey()));
        $this->on(IssueConnection::class, function (Model $record): void {
            $workspaceId = Project::query()->whereKey($record->getAttribute('project_id'))->value('workspace_id');

            if ($workspaceId !== null) {
                $this->changes()->workspace((int) $workspaceId);
            }
        });
    }

    /**
     * @param  class-string<Model>  $model
     * @param  Closure(Model): void  $note
     */
    private function on(string $model, Closure $note): void
    {
        $model::created($note);
        $model::deleted($note);
        $model::updated(function (Model $record) use ($note): void {
            if (array_diff(array_keys($record->getChanges()), self::OWN_NOTES) !== []) {
                $note($record);
            }
        });
    }

    private function changes(): ChangeCollector
    {
        return $this->app->make(ChangeCollector::class);
    }
}
