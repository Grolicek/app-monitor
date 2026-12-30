<?php

declare(strict_types=1);

namespace Tests\Feature\Problems;

use App\Core\Contracts\Channel as ChannelContract;
use App\Core\Contracts\EventStore;
use App\Core\Contracts\ProblemRecorder;
use App\Core\Data\IncomingEvent;
use App\Core\Data\ProblemMessage;
use App\Core\Data\ProblemReport;
use App\Core\Enums\EventType;
use App\Core\Enums\NotificationReason;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\Severity;
use App\Core\ModuleRegistry;
use App\Models\Channel;
use App\Models\Environment;
use App\Models\Problem;
use App\Models\Project;
use App\Models\Workspace;
use App\Modules\Problems\Channels\DeliveryFailed;
use App\Modules\Problems\Evaluation\EnvironmentEvaluator;
use App\Modules\Problems\Notifications\NotificationPlanner;
use Carbon\CarbonImmutable;

final class RecordingChannel implements ChannelContract
{
    /** @var list<ProblemMessage> */
    public static array $messages = [];

    public static ?string $failure = null;

    public static function key(): string
    {
        return 'recording';
    }

    public static function rules(): array
    {
        return [];
    }

    public function send(array $config, ProblemMessage $message): void
    {
        if (self::$failure !== null) {
            throw new DeliveryFailed(self::$failure);
        }

        self::$messages[] = $message;
    }

    /**
     * @return list<string>
     */
    public static function reasons(): array
    {
        return array_map(fn (ProblemMessage $message): string => $message->reason->value, self::$messages);
    }
}

function startOn(string $moment = '2026-03-04 12:00:00'): void
{
    CarbonImmutable::setTestNow(CarbonImmutable::parse($moment, 'UTC'));
    RecordingChannel::$messages = [];
    RecordingChannel::$failure = null;
    app(ModuleRegistry::class)->register(ChannelContract::class, RecordingChannel::class);
}

/**
 * @param  array<string, mixed>  $environment
 * @param  array<string, mixed>  $project
 * @param  array<string, mixed>  $workspace
 */
function environment(array $environment = [], array $project = [], array $workspace = []): Environment
{
    $workspace = Workspace::factory()->create($workspace);
    $project = Project::factory()->for($workspace)->create($project);

    return Environment::factory()->for($project)->create($environment)->fresh(['project.workspace']);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function channelFor(Environment $environment, array $attributes = []): Channel
{
    return Channel::query()->create([
        'workspace_id' => $environment->project->workspace_id,
        'type' => 'recording',
        'name' => 'Team',
        'config' => [],
        ...$attributes,
    ])->refresh();
}

function report(
    ProblemKind $kind = ProblemKind::Exception,
    Severity $severity = Severity::Warning,
    string $key = 'one',
    int $occurrences = 1,
    ?int $serviceId = null,
    ?CarbonImmutable $occurredAt = null,
): ProblemReport {
    return new ProblemReport(
        kind: $kind,
        fingerprint: "{$kind->value}:{$key}",
        title: "Problem {$key}",
        severity: $severity,
        occurredAt: $occurredAt ?? CarbonImmutable::now(),
        serviceId: $serviceId,
        occurrences: $occurrences,
        context: ['message' => 'Broken'],
    );
}

function record(Environment $environment, ProblemReport $report): Problem
{
    return app(ProblemRecorder::class)->record($environment, $report)->refresh();
}

function evaluate(Environment $environment): void
{
    app(EnvironmentEvaluator::class)->evaluate($environment->fresh(['project.workspace']));
}

function plan(Environment $environment): void
{
    app(NotificationPlanner::class)->plan($environment->fresh(['project.workspace']));
}

function minutesPass(int $minutes): void
{
    CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes($minutes));
}

/**
 * @param  array<string, mixed>  $payload
 */
function events(
    Environment $environment,
    EventType $type,
    int $count = 1,
    ?string $status = null,
    string $group = 'group',
    ?int $statusCode = null,
    ?int $milliseconds = null,
    ?string $traceId = null,
    array $payload = [],
    ?CarbonImmutable $occurredAt = null,
): void {
    $events = [];

    for ($index = 0; $index < $count; $index++) {
        $events[] = new IncomingEvent(
            type: $type,
            occurredAt: $occurredAt ?? CarbonImmutable::now(),
            groupKey: $group,
            name: $group,
            status: $status,
            durationMicroseconds: $milliseconds === null ? null : $milliseconds * 1000,
            statusCode: $statusCode,
            traceId: $traceId,
            payload: $payload,
        );
    }

    app(EventStore::class)->append($environment, $events);
}

/**
 * @return list<string>
 */
function reasonsOf(NotificationReason ...$reasons): array
{
    return array_values(array_map(fn (NotificationReason $reason): string => $reason->value, $reasons));
}
