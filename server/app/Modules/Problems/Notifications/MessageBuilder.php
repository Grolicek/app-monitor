<?php

declare(strict_types=1);

namespace App\Modules\Problems\Notifications;

use App\Core\Data\ProblemMessage;
use App\Core\Enums\NotificationReason;
use App\Core\Enums\ProblemActivityType;
use App\Core\Enums\ProblemState;
use App\Core\Enums\Severity;
use App\Models\Channel;
use App\Models\Problem;
use App\Models\Project;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

final class MessageBuilder
{
    private const int MAXIMUM_ERROR_LENGTH = 400;

    private const int MAXIMUM_DIGEST_ITEMS = 25;

    public function forProblem(Problem $problem, NotificationReason $reason, ?string $locale = null): ProblemMessage
    {
        $problem->loadMissing(['environment.project.workspace', 'service']);
        $workspace = $this->speaking($problem->environment->project->workspace, $locale);

        return new ProblemMessage(
            reason: $reason,
            title: $problem->title,
            summary: $this->summary($problem, $reason, $workspace),
            severity: $problem->severity,
            url: $this->problemUrl($workspace, $problem),
            facts: $this->facts($problem, $workspace),
            problemId: $problem->id,
            place: [
                'project' => $problem->environment->project->name,
                'environment' => $problem->environment->name,
                'isProduction' => $problem->environment->is_production,
                'service' => $problem->service?->name,
            ],
            locale: $workspace->locale,
            kind: $problem->kind,
            state: $problem->state,
            occurrences: $problem->occurrences,
        );
    }

    /**
     * @param  Collection<int, Problem>  $problems  The most urgent first, with environment and project loaded.
     */
    public function digest(Workspace $workspace, Collection $problems, CarbonImmutable $newSince, ?string $locale = null): ProblemMessage
    {
        $workspace = $this->speaking($workspace, $locale);
        $locale = $workspace->locale;
        $total = $problems->count();
        $shown = $problems->take(self::MAXIMUM_DIGEST_ITEMS);
        $critical = $problems->where('severity', Severity::Critical)->count();
        $new = $problems->filter(fn (Problem $problem): bool => $problem->opened_at->isAfter($newSince))->count();

        $summary = __('notifications.digest.summary', [
            'critical' => $critical,
            'warning' => $total - $critical,
            'new' => $new,
        ], $locale);

        if ($total > $shown->count()) {
            $summary .= ' '.trans_choice('notifications.digest.more', $total - $shown->count(), ['shown' => $shown->count()], $locale);
        }

        return new ProblemMessage(
            reason: NotificationReason::Digest,
            title: trans_choice('notifications.digest.title', $total, [], $locale),
            summary: $summary,
            severity: $critical > 0 ? Severity::Critical : Severity::Warning,
            url: $this->listUrl($workspace),
            items: array_values($shown->map(fn (Problem $problem): array => [
                'title' => $problem->title,
                'severity' => $problem->severity->value,
                'place' => $problem->environment->project->name.', '.$problem->environment->name,
                'note' => $this->digestNote($problem, $workspace),
                'url' => $this->problemUrl($workspace, $problem),
            ])->all()),
            locale: $locale,
        );
    }

    public function issueFlood(Project $project, int $limit, ?string $locale = null): ProblemMessage
    {
        $workspace = $this->speaking($project->workspace, $locale);

        return new ProblemMessage(
            reason: NotificationReason::IssueFlood,
            title: __('notifications.issue_flood.title', ['project' => $project->name], $workspace->locale),
            summary: __('notifications.issue_flood.summary', ['limit' => $limit], $workspace->locale),
            severity: Severity::Warning,
            url: $this->listUrl($workspace),
            locale: $workspace->locale,
        );
    }

    public function test(Channel $channel): ProblemMessage
    {
        $workspace = $channel->workspace;

        return new ProblemMessage(
            reason: NotificationReason::Test,
            title: __('notifications.test.title', ['name' => $channel->name], $workspace->locale),
            summary: __('notifications.test.summary', [], $workspace->locale),
            url: $this->listUrl($workspace),
            locale: $workspace->locale,
        );
    }

    /**
     * A member reads the message in the own language, a channel in the one of the workspace.
     */
    private function speaking(Workspace $workspace, ?string $locale): Workspace
    {
        return $locale === null ? $workspace : (clone $workspace)->setAttribute('locale', $locale);
    }

    private function summary(Problem $problem, NotificationReason $reason, Workspace $workspace): string
    {
        $end = $problem->resolved_at ?? CarbonImmutable::now();
        $start = $reason === NotificationReason::Escalated ? $problem->alerted_at ?? $problem->opened_at : $problem->opened_at;
        $key = $reason->value;
        $name = null;

        if ($reason === NotificationReason::Resolved) {
            $name = $this->resolvedBy($problem);
            $key = $name === null ? 'resolved' : 'resolved_by_person';
        }

        return __("notifications.summary.{$key}", [
            'time' => $this->time($start, $workspace),
            'duration' => $this->duration($start, $end, $workspace->locale),
            'name' => $name ?? '',
        ], $workspace->locale);
    }

    private function digestNote(Problem $problem, Workspace $workspace): string
    {
        $replace = ['time' => $this->time($problem->opened_at, $workspace)];

        if (! $problem->kind->isCodeProblem()) {
            return __('notifications.digest.open_since', $replace, $workspace->locale);
        }

        return trans_choice('notifications.digest.note', $problem->occurrences, $replace, $workspace->locale);
    }

    private function resolvedBy(Problem $problem): ?string
    {
        return $problem->activities()
            ->with('user')
            ->where('type', ProblemActivityType::Resolved)
            ->latest('id')
            ->first()
            ?->user
            ?->name;
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private function facts(Problem $problem, Workspace $workspace): array
    {
        $context = $problem->context;
        $location = $context['file'] ?? null;
        $line = $context['line'] ?? null;
        $affected = $problem->children()->whereNot('state', ProblemState::Resolved)->count();
        $occurrences = trans_choice('notifications.fact.occurrences_value', $problem->occurrences, [], $workspace->locale);

        $values = [
            'project' => $problem->environment->project->name,
            'environment' => $problem->environment->name,
            'service' => $problem->service?->name,
            'started' => $this->time($problem->opened_at, $workspace),
            'occurrences' => $problem->kind->isCodeProblem() ? $occurrences : null,
            'release' => $problem->release,
            'error' => $this->shortened($context['message'] ?? null),
            'location' => is_string($location) && $location !== '' ? $location.($line === null ? '' : ":{$line}") : null,
            'affected' => $affected > 0 ? (string) $affected : null,
        ];

        $facts = [];

        foreach ($values as $name => $value) {
            if ($value !== null && $value !== '') {
                $facts[] = ['label' => __("notifications.fact.{$name}", [], $workspace->locale), 'value' => $value];
            }
        }

        foreach ($context['facts'] ?? [] as $fact) {
            $facts[] = ['label' => (string) $fact['label'], 'value' => (string) $this->shortened($fact['value'])];
        }

        return $facts;
    }

    private function shortened(mixed $text): ?string
    {
        return is_scalar($text) ? mb_strimwidth((string) $text, 0, self::MAXIMUM_ERROR_LENGTH, '…') : null;
    }

    private function time(CarbonInterface $moment, Workspace $workspace): string
    {
        $format = __('notifications.time_format', [], $workspace->locale);

        return $moment->toImmutable()->setTimezone($workspace->timezone)->locale($workspace->locale)->isoFormat($format);
    }

    private function duration(CarbonInterface $start, CarbonInterface $end, string $locale): string
    {
        return $end->toImmutable()->locale($locale)->diffForHumans($start, [
            'syntax' => CarbonInterface::DIFF_ABSOLUTE,
            'parts' => 2,
            'skip' => $start->diffInMinutes($end) >= 1 ? ['second'] : [],
        ]);
    }

    private function problemUrl(Workspace $workspace, Problem $problem): string
    {
        return $this->listUrl($workspace)."/{$problem->id}";
    }

    private function listUrl(Workspace $workspace): string
    {
        return rtrim((string) config('app.url'), '/')."/{$workspace->slug}/problems";
    }
}
