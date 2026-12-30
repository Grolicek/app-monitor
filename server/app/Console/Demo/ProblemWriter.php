<?php

declare(strict_types=1);

namespace App\Console\Demo;

use App\Core\Enums\EventType;
use App\Core\Enums\ProblemActivityType;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Core\Enums\Severity;
use App\Models\Check;
use App\Models\Environment;
use App\Models\IssueConnection;
use App\Models\MetricBucket;
use App\Models\Problem;
use App\Models\ProblemIssue;
use App\Models\Queue;
use App\Models\ScheduledTask;
use App\Models\Service;
use App\Models\User;
use App\Modules\Ingest\Storage\GroupHash;
use Carbon\CarbonImmutable;

/**
 * Tells the story behind the traffic as problems of every kind and state. Times are minutes ago.
 */
final readonly class ProblemWriter
{
    private const int DAY = 1440;

    /** @param  array<string, Environment>  $environments  Keyed by project slug and environment slug. */
    public function __construct(
        private array $environments,
        private User $owner,
        private User $colleague,
        private IssueConnection $connection,
        private CarbonImmutable $now,
    ) {}

    public function write(): void
    {
        $this->shopProblems();
        $this->warehouseProblems();
        $this->bookingProblems();
        $this->notificationProblems();
    }

    private function shopProblems(): void
    {
        $gateway = $this->code('shop/production', 'gateway', Severity::Critical, 140, 0, ['owner_id' => $this->owner->id], service: 'Web');
        $this->tell($gateway, [
            [140, ProblemActivityType::Opened, null, ['severity' => 'warning', 'release' => '4.18.2']],
            [139, ProblemActivityType::Notified, null, ['reason' => 'opened', 'channel' => 'Operations mail']],
            [118, ProblemActivityType::Worsened, null, ['from' => 'warning', 'to' => 'critical']],
            [117, ProblemActivityType::Notified, null, ['reason' => 'worsened', 'channel' => 'On call webhook']],
            [104, ProblemActivityType::Assigned, $this->colleague, ['ownerId' => $this->owner->id, 'ownerName' => $this->owner->name]],
            [96, ProblemActivityType::Commented, $this->owner, ['text' => 'The provider reports a partial outage. Card payments are affected, bank transfers still work.']],
            [95, ProblemActivityType::IssueCreated, null, ['externalId' => '412', 'url' => 'https://gitlab.example.com/shop/web/-/issues/412']],
        ]);
        $this->issue($gateway, '412');

        $cart = $this->code('shop/production', 'cart', Severity::Warning, 9 * self::DAY, 40, ['regressions' => 1, 'opened_at' => $this->ago(130)], service: 'Web');
        $this->tell($cart, [
            [9 * self::DAY, ProblemActivityType::Opened, null, ['severity' => 'warning', 'release' => '4.18.0']],
            [8 * self::DAY, ProblemActivityType::IssueCreated, null, ['externalId' => '398', 'url' => 'https://gitlab.example.com/shop/web/-/issues/398']],
            [6 * self::DAY, ProblemActivityType::Resolved, $this->colleague, ['cause' => 'person']],
            [130, ProblemActivityType::Reopened, null, ['regression' => true, 'release' => '4.18.2']],
        ]);
        $this->issue($cart, '398');

        $stock = $this->code('shop/production', 'stock', Severity::Warning, 700, 15, [
            'state' => ProblemState::Acknowledged, 'acknowledged_at' => $this->ago(610), 'owner_id' => $this->colleague->id,
        ], 'The job App\Jobs\SyncStockLevels failed', 'Worker');
        $this->tell($stock, [
            [700, ProblemActivityType::Opened, null, ['severity' => 'warning', 'release' => '4.18.1']],
            [610, ProblemActivityType::Acknowledged, $this->colleague, []],
            [608, ProblemActivityType::Commented, $this->colleague, ['text' => 'The supplier lowered the request limit. I will add a pause between the pages.']],
        ]);

        $this->condition('shop/production', ProblemKind::SlowRoute, Severity::Warning, 360, 1, 'GET /products/{product}/recommendations is slow', [
            ['Slowest 5% take over', '3.9 s'], ['Limit', '2 s'], ['Requests', '61'],
        ], fingerprint: GroupHash::of('GET|HEAD,,/products/{product}/recommendations'));

        $errors = $this->condition('shop/production', ProblemKind::ServerErrors, Severity::Critical, 11 * self::DAY, 11 * self::DAY - 35, 'Many requests end with a server error', [
            ['Server errors', '212'], ['Requests', '1840'], ['Share', '11.5%'], ['Most affected route', 'GET /search (187)'],
        ], fingerprint: 'requests', changes: $this->resolved(11 * self::DAY - 35));
        $this->tell($errors, [
            [11 * self::DAY, ProblemActivityType::Opened, null, ['severity' => 'critical', 'release' => '4.17.3']],
            [11 * self::DAY - 6, ProblemActivityType::Acknowledged, $this->owner, []],
            [11 * self::DAY - 35, ProblemActivityType::Resolved, null, ['cause' => 'cleared']],
        ]);

        $this->code('shop/staging', 'label', Severity::Warning, 3 * self::DAY, 65);
    }

    private function warehouseProblems(): void
    {
        $database = $this->condition('warehouse/production', ProblemKind::Health, Severity::Critical, 24, 0, 'Database reports a failure: connections', [
            ['Last contact', $this->clock(0)], ['connections', '100 of 100, No connection is free for new clients.'],
        ], 'Database', message: 'No connection is free for new clients.');
        $this->tell($database, [
            [24, ProblemActivityType::Opened, null, ['severity' => 'critical', 'release' => null]],
            [24, ProblemActivityType::Notified, null, ['reason' => 'opened', 'channel' => 'On call webhook']],
        ]);

        $this->condition('warehouse/production', ProblemKind::Health, Severity::Critical, 22, 0, 'API reports a failure: database:connected', [
            ['Last contact', $this->clock(0)], ['database:connected', 'false, FATAL: sorry, too many clients already'],
        ], 'API', changes: ['parent_id' => $database->id]);
        $this->condition('warehouse/production', ProblemKind::StuckQueue, Severity::Critical, 19, 0, 'The queue picking does not move', [
            ['Waiting jobs', '184'], ['Running jobs', '0'], ['Oldest due job waits', '21 minutes 50 seconds'],
        ], 'Worker', 'picking', ['parent_id' => $database->id]);
        $this->code('warehouse/production', 'picking', Severity::Critical, 26, 0, ['parent_id' => $database->id], 'The job App\Jobs\PlanPickingRoute failed', 'Worker');

        $recount = $this->condition('warehouse/production', ProblemKind::ScheduledTask, Severity::Warning, 2 * self::DAY, 200, 'The scheduled task php artisan stock:recount failed', [
            ['Schedule', '30 2 * * * UTC'], ['Last run', $this->clock(200)], ['Failed or missed in a row', '2'],
        ], fingerprint: 'php artisan stock:recount', changes: ['occurrences' => 2]);
        $this->tell($recount, [[2 * self::DAY, ProblemActivityType::Opened, null, ['severity' => 'warning', 'release' => '2026.12.3']]]);

        $silence = $this->condition('warehouse/staging', ProblemKind::Silence, Severity::Critical, 1897, 0, 'Worker is silent', [
            ['Last contact', $this->clock(1900)], ['Expected every', '1 minute'],
        ], 'Worker', changes: ['state' => ProblemState::Muted]);
        $this->tell($silence, [
            [1897, ProblemActivityType::Opened, null, ['severity' => 'critical', 'release' => null]],
            [1840, ProblemActivityType::Muted, $this->colleague, ['minutes' => null, 'until' => null]],
            [1839, ProblemActivityType::Commented, $this->colleague, ['text' => 'The staging worker stays off until the new release is ready.']],
        ]);
    }

    private function bookingProblems(): void
    {
        $this->condition('booking/production', ProblemKind::Certificate, Severity::Warning, 5 * self::DAY, 10, 'The certificate check booking.example.com needs attention', [
            ['Last measured', $this->clock(10)],
        ], fingerprint: 'Certificate of booking.example.com', message: 'The certificate ends in 16 days.', changes: ['owner_id' => $this->owner->id]);

        $conflict = $this->code('booking/production', 'calendar', Severity::Warning, 12 * self::DAY, 25, [
            'state' => ProblemState::Muted, 'muted_until' => $this->now->addDays(3),
        ], service: 'API');
        $this->tell($conflict, [
            [12 * self::DAY, ProblemActivityType::Opened, null, ['severity' => 'warning', 'release' => 'v9.1.0']],
            [4 * self::DAY, ProblemActivityType::Muted, $this->owner, ['minutes' => 7 * self::DAY, 'until' => $this->now->addDays(3)->toIso8601String()]],
        ]);

        $check = $this->condition('booking/production', ProblemKind::Check, Severity::Critical, 3 * self::DAY, 3 * self::DAY - 9, 'The check Public calendar fails', [
            ['Last measured', $this->clock(3 * self::DAY - 9)],
        ], 'API', 'Public calendar', $this->resolved(3 * self::DAY - 9), 'The page answered with status 502.');
        $this->tell($check, [
            [3 * self::DAY, ProblemActivityType::Opened, null, ['severity' => 'critical', 'release' => 'v9.2.0']],
            [3 * self::DAY - 9, ProblemActivityType::Resolved, null, ['cause' => 'cleared']],
        ]);
    }

    private function notificationProblems(): void
    {
        $silence = $this->condition('notification-hub/production', ProblemKind::Silence, Severity::Critical, 8 * self::DAY, 8 * self::DAY - 12, 'SMS gateway is silent', [
            ['Last contact', $this->clock(8 * self::DAY + 3)], ['Expected every', '1 minute'],
        ], 'SMS gateway', changes: $this->resolved(8 * self::DAY - 12));
        $this->tell($silence, [
            [8 * self::DAY, ProblemActivityType::Opened, null, ['severity' => 'critical', 'release' => '1.7.0']],
            [8 * self::DAY - 4, ProblemActivityType::Acknowledged, $this->colleague, []],
            [8 * self::DAY - 12, ProblemActivityType::Resolved, null, ['cause' => 'cleared']],
        ]);

        $this->condition('notification-hub/staging', ProblemKind::Health, Severity::Warning, 90, 0, 'SMS gateway reports a warning: modem:signal', [
            ['Last contact', $this->clock(0)], ['modem:signal', '-104 dBm, The signal is weak.'],
        ], 'SMS gateway', message: 'The signal is weak.');
        $this->condition('notification-hub/staging', ProblemKind::StuckQueue, Severity::Warning, 4, 0, 'The queue sms does not move', [
            ['Waiting jobs', '23'], ['Running jobs', '1'], ['Oldest due job waits', '9 minutes'],
        ], fingerprint: 'sms');
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function code(
        string $place,
        string $trace,
        Severity $severity,
        int $first,
        int $last,
        array $changes = [],
        ?string $title = null,
        ?string $service = null,
    ): Problem {
        $environment = $this->environments[$place];
        $exception = DemoTraces::all()[$trace];
        $isJob = $title !== null && $exception['source'] === EventType::JobAttempt;
        $hash = GroupHash::of($isJob ? $exception['originName'] : $exception['key']);
        $facts = [['label' => 'Happened in', 'value' => $exception['originName']]];

        return $this->create($environment, $service, [
            'kind' => $isJob ? ProblemKind::FailedJob : ProblemKind::Exception,
            'fingerprint' => ($isJob ? 'failed_job:' : 'exception:').$hash,
            'title' => $title ?? $exception['title'],
            'severity' => $severity,
            'occurrences' => $this->occurrences($environment, $hash, $isJob, $first),
            'release' => $environment->current_release,
            'context' => [...array_diff_key($exception['payload'], ['origin' => 0, 'originName' => 0]), 'facts' => $facts],
            ...$this->times($first, $last),
            ...$changes,
        ]);
    }

    /**
     * @param  list<array{string, string}>  $facts
     * @param  array<string, mixed>  $changes
     */
    private function condition(
        string $place,
        ProblemKind $kind,
        Severity $severity,
        int $first,
        int $last,
        string $title,
        array $facts,
        ?string $service = null,
        ?string $fingerprint = null,
        array $changes = [],
        ?string $message = null,
    ): Problem {
        $environment = $this->environments[$place];

        return $this->create($environment, $service, [
            'kind' => $kind,
            'fingerprint' => "{$kind->value}:".$this->subject($environment, $kind, $fingerprint, $service),
            'title' => $title,
            'severity' => $severity,
            'context' => array_filter([
                'message' => $message,
                'facts' => array_map(fn (array $fact): array => ['label' => $fact[0], 'value' => $fact[1]], $facts),
            ]),
            ...$this->times($first, $last),
            ...$changes,
        ]);
    }

    /**
     * The same subject the detector of this kind would put into the fingerprint.
     */
    private function subject(Environment $environment, ProblemKind $kind, ?string $name, ?string $service): string
    {
        return (string) match ($kind) {
            ProblemKind::StuckQueue => Queue::query()->where('environment_id', $environment->id)->where('name', $name)->value('id'),
            ProblemKind::Certificate, ProblemKind::Check => Check::query()->where('environment_id', $environment->id)->where('name', $name)->value('id'),
            ProblemKind::ScheduledTask => ScheduledTask::query()->where('environment_id', $environment->id)->where('name', $name)->value('group_hash'),
            ProblemKind::Health, ProblemKind::Silence => $this->service($environment, (string) $service)->id,
            default => $name,
        };
    }

    /** @param  array<string, mixed>  $values */
    private function create(Environment $environment, ?string $service, array $values): Problem
    {
        return $environment->problems()->create([
            'service_id' => $service === null ? null : $this->service($environment, $service)->id,
            'alerted_at' => $values['opened_at'],
            'last_notified_at' => $this->now,
            ...$values,
        ]);
    }

    private function service(Environment $environment, string $name): Service
    {
        return $environment->services()->where('name', $name)->firstOrFail();
    }

    private function occurrences(Environment $environment, string $hash, bool $countsFailures, int $firstMinutesAgo): int
    {
        $count = MetricBucket::query()
            ->where('environment_id', $environment->id)
            ->where('resolution', 'hour')
            ->where('type', $countsFailures ? EventType::JobAttempt : EventType::Exception)
            ->where('group_hash', $hash)
            ->where('starts_at', '>=', $this->ago($firstMinutesAgo)->startOfHour())
            ->sum($countsFailures ? 'failures' : 'count');

        return max(1, (int) $count);
    }

    /** @return array<string, CarbonImmutable> */
    private function times(int $first, int $last): array
    {
        return ['first_seen_at' => $this->ago($first), 'opened_at' => $this->ago($first), 'last_seen_at' => $this->ago($last)];
    }

    /** @return array<string, mixed> */
    private function resolved(int $minutesAgo): array
    {
        return ['state' => ProblemState::Resolved, 'resolved_at' => $this->ago($minutesAgo)];
    }

    /** @param  list<array{int, ProblemActivityType, User|null, array<string, mixed>}>  $story */
    private function tell(Problem $problem, array $story): void
    {
        foreach ($story as [$minutesAgo, $type, $user, $data]) {
            $problem->activities()->create([
                'type' => $type, 'user_id' => $user?->id, 'data' => $data, 'created_at' => $this->ago($minutesAgo),
            ]);
        }
    }

    private function issue(Problem $problem, string $number): void
    {
        ProblemIssue::query()->create([
            'problem_id' => $problem->id,
            'issue_connection_id' => $this->connection->id,
            'external_id' => $number,
            'url' => "https://gitlab.example.com/shop/web/-/issues/{$number}",
            'reported_occurrences' => $problem->occurrences,
            'synced_at' => $this->now,
        ]);
    }

    private function ago(int $minutes): CarbonImmutable
    {
        return $this->now->subMinutes($minutes);
    }

    private function clock(int $minutesAgo): string
    {
        return $this->ago($minutesAgo)->isoFormat('D MMM YYYY, HH:mm z');
    }
}
