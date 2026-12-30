<?php

declare(strict_types=1);

namespace App\Console\Demo;

use App\Core\Enums\EventType;
use App\Core\Enums\MemberRole;
use App\Core\Enums\ServiceStatus;
use App\Core\Enums\Severity;
use App\Http\Api\Support\AccessToken;
use App\Models\Environment;
use App\Models\Project;
use App\Models\Queue;
use App\Models\Service;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Problems\Evaluation\EvaluationState;
use Carbon\CarbonImmutable;
use Cron\CronExpression;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use SensitiveParameter;

final class DemoWorkspace
{
    public const string SLUG = 'demo';

    public const string OWNER_EMAIL = 'demo@example.com';

    private const string MARK = 'isDemo';

    private const int PRODUCTION_TRACES = 420;

    private const int STAGING_TRACES = 60;

    private const int SAMPLE_MINUTES = 1440;

    private const int SAMPLE_STEP_MINUTES = 3;

    public function __construct(
        private readonly TrafficWriter $traffic,
        private readonly EventWriter $events,
        private readonly DemoRandom $random,
    ) {}

    public function replace(#[SensitiveParameter] string $password): Workspace
    {
        return DB::transaction(function () use ($password): Workspace {
            $this->removePrevious();
            $now = CarbonImmutable::now()->startOfSecond();
            $workspace = Workspace::query()->create([
                'name' => 'Demo', 'slug' => self::SLUG, 'settings' => [self::MARK => true, 'digestTime' => '08:00'],
            ]);
            $owner = $this->person($workspace, 'Dana Novak', self::OWNER_EMAIL, MemberRole::Owner, $password);
            $colleague = $this->person($workspace, 'Marek Horvath', 'marek@example.com', MemberRole::Member, Str::random(40));
            $environments = [];

            foreach (DemoCatalog::projects() as $definition) {
                $project = $workspace->projects()->create([
                    'name' => $definition['name'],
                    'slug' => $definition['slug'],
                    'platform' => $definition['platform'],
                    'observe_only' => $definition['slug'] === 'notification-hub',
                ]);

                foreach ($definition['environments'] as $values) {
                    $environment = $this->environment($project, $values, $now);
                    $environments["{$project->slug}/{$environment->slug}"] = $environment;
                }
            }

            $this->checks($environments, $now);
            $connection = $workspace->projects()->where('slug', 'shop')->firstOrFail()->issueConnection()->create([
                'type' => 'gitlab',
                'config' => ['baseUrl' => 'https://gitlab.example.com', 'project' => 'shop/web', 'token' => Str::random(20)],
            ]);
            (new ProblemWriter($environments, $owner, $colleague, $connection, $now))->write();
            $this->settings($workspace, $now);

            return $workspace;
        });
    }

    private function removePrevious(): void
    {
        $previous = Workspace::query()->where('slug', self::SLUG)->first();

        if ($previous === null) {
            return;
        }

        if (($previous->settings[self::MARK] ?? false) !== true) {
            throw new RuntimeException('A workspace with the address demo exists and was not created by this command.');
        }

        $previous->delete();
    }

    private function person(Workspace $workspace, string $name, string $email, MemberRole $role, #[SensitiveParameter] string $password): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);

        if ($user->exists && $user->memberships()->exists()) {
            throw new RuntimeException("The account {$email} belongs to another workspace.");
        }

        $user->forceFill([
            'name' => $name,
            'password' => $password,
            'invited_at' => null,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
        $workspace->memberships()->create(['user_id' => $user->id, 'role' => $role]);

        return $user;
    }

    /** @param  array<string, mixed>  $values */
    private function environment(Project $project, array $values, CarbonImmutable $now): Environment
    {
        $environment = $project->environments()->create([
            'name' => $values['name'],
            'slug' => Str::slug($values['name']),
            'is_production' => $values['isProduction'],
            'last_event_at' => $now->subSeconds(8),
            'current_release' => $values['releases'][0],
            'limits' => $values['isProduction'] ? [] : ['silence_minutes' => 10],
            ...AccessToken::generate()->columns(),
        ]);

        $this->releases($environment, $values, $now);
        $this->services($environment, $values['services'], $now);
        $this->queues($environment, $values['queues'], $now);
        $this->tasks($environment, $values['groups'], $now);
        $this->traffic->write($environment, $values['groups'], $now);
        $this->events->write(
            $environment,
            $values['groups'],
            $values['hosts'],
            $now,
            $values['isProduction'] ? self::PRODUCTION_TRACES : self::STAGING_TRACES,
        );
        $this->skipEvaluatedEvents($environment, $now);

        return $environment;
    }

    /** @param  array<string, mixed>  $values */
    private function releases(Environment $environment, array $values, CarbonImmutable $now): void
    {
        $minutesAgo = $values['releasedMinutesAgo'];

        foreach ($values['releases'] as $version) {
            $environment->releases()->create([
                'version' => $version,
                'reference' => $this->random->hexadecimal(40),
                'deployed_at' => $now->subMinutes($minutesAgo),
            ]);
            $minutesAgo += $this->random->between(2 * 1440, 6 * 1440);
        }
    }

    /** @param  list<array<string, mixed>>  $definitions */
    private function services(Environment $environment, array $definitions, CarbonImmutable $now): void
    {
        /** @var array<string, Service> $services */
        $services = [];

        foreach ($definitions as $definition) {
            $isSilent = $definition['status'] === ServiceStatus::Silent;
            $services[$definition['name']] = $environment->services()->create([
                'name' => $definition['name'],
                'slug' => Str::slug($definition['name']),
                'kind' => $definition['kind'],
                'status' => $definition['status'],
                'status_since' => $now->subMinutes($definition['sinceMinutes']),
                'last_seen_at' => $isSilent ? $now->subMinutes($definition['sinceMinutes'] + 3) : $now->subSeconds($this->random->between(4, 50)),
                'expected_every_seconds' => 60,
                'release' => in_array($definition['kind'], ['database', 'cache', 'broker'], true) ? null : $environment->current_release,
                'health' => $definition['health'],
            ]);
        }

        foreach ($definitions as $definition) {
            $required = array_map(fn (string $name): int => $services[$name]->id, $definition['dependsOn']);
            $services[$definition['name']]->dependencies()->attach($required);
        }
    }

    /** @param  list<array{string, string, int, int}>  $definitions */
    private function queues(Environment $environment, array $definitions, CarbonImmutable $now): void
    {
        foreach ($definitions as [$connection, $name, $waiting, $oldestDueSeconds]) {
            $queue = $environment->queues()->create([
                'connection' => $connection,
                'name' => $name,
                'waiting' => $waiting,
                'delayed' => $this->random->between(0, 4),
                'reserved' => $oldestDueSeconds > 600 ? 0 : min(2, $waiting),
                'oldest_due_seconds' => $oldestDueSeconds,
                'measured_at' => $now->subSeconds(20),
                'last_heartbeat_at' => $oldestDueSeconds > 600 ? $now->subMinutes(22) : $now->subSeconds(40),
            ]);
            $this->samples($queue, $now);
        }
    }

    private function samples(Queue $queue, CarbonImmutable $now): void
    {
        $rows = [];
        $isGrowing = $queue->oldest_due_seconds > 300;
        $usual = $isGrowing ? 3 : $queue->waiting;

        for ($minutesAgo = self::SAMPLE_MINUTES; $minutesAgo >= 0; $minutesAgo -= self::SAMPLE_STEP_MINUTES) {
            $share = $isGrowing ? max(0, 1 - $minutesAgo / max(1, $queue->oldest_due_seconds / 60)) : 0;
            $rows[] = [
                'queue_id' => $queue->id,
                'waiting' => $this->random->poisson($usual * 0.8) + (int) round($share * $queue->waiting),
                'oldest_due_seconds' => (int) round($share * $queue->oldest_due_seconds),
                'measured_at' => $now->subMinutes($minutesAgo),
            ];
        }

        DB::table('queue_samples')->insert($rows);
    }

    /** @param  list<DemoGroup>  $groups */
    private function tasks(Environment $environment, array $groups, CarbonImmutable $now): void
    {
        foreach ($groups as $group) {
            if ($group->type !== EventType::ScheduledTask) {
                continue;
            }

            $schedule = new CronExpression((string) $group->cron);
            $isFailing = $environment->is_production && str_contains($group->name, 'recount');
            $environment->scheduledTasks()->create([
                'group_hash' => $group->hash(),
                'name' => $group->name,
                'cron' => $group->cron,
                'timezone' => 'UTC',
                'last_status' => $isFailing ? 'failed' : 'processed',
                'last_run_at' => CarbonImmutable::instance($schedule->getPreviousRunDate($now, 0, true, 'UTC')),
                'last_duration_us' => (int) ($group->usualMilliseconds * 1000 * (0.9 + 0.2 * $this->random->fraction())),
                'next_due_at' => CarbonImmutable::instance($schedule->getNextRunDate($now, 0, false, 'UTC')),
                'consecutive_failures' => $isFailing ? 2 : 0,
                'listed_at' => $now,
            ]);
        }
    }

    /**
     * The problems of the demo are written by hand, so the detectors start after the events that belong to them.
     */
    private function skipEvaluatedEvents(Environment $environment, CarbonImmutable $now): void
    {
        $lastId = (int) $environment->events()->max('id');
        EvaluationState::query()->create([
            'environment_id' => $environment->id,
            'exception_event_id' => $lastId,
            'failed_job_event_id' => $lastId,
            'evaluated_at' => $now,
        ]);
    }

    /** @param  array<string, Environment>  $environments */
    private function checks(array $environments, CarbonImmutable $now): void
    {
        $booking = $environments['booking/production'];
        $rows = [
            [$environments['shop/production'], 'http', 'Shop front page', ['url' => 'https://shop.example.com', 'expectedStatus' => 200], 'Web', ServiceStatus::Ok, 'Answered with status 200 in 184 ms.', 60],
            [$environments['shop/production'], 'certificate', 'Certificate of shop.example.com', ['host' => 'shop.example.com', 'port' => 443], null, ServiceStatus::Ok, 'The certificate ends in 68 days.', 3600],
            [$booking, 'certificate', 'Certificate of booking.example.com', ['host' => 'booking.example.com', 'port' => 443], null, ServiceStatus::Warning, 'The certificate ends in 16 days.', 3600],
            [$booking, 'http', 'Public calendar', ['url' => 'https://booking.example.com/rooms', 'expectedStatus' => 200], 'API', ServiceStatus::Ok, 'Answered with status 200 in 96 ms.', 60],
        ];

        foreach ($rows as [$environment, $type, $name, $config, $service, $status, $summary, $interval]) {
            $environment->checks()->create([
                'type' => $type,
                'name' => $name,
                'config' => $config,
                'service_id' => $service === null ? null : $environment->services()->where('name', $service)->value('id'),
                'interval_seconds' => $interval,
                'last_status' => $status,
                'last_summary' => $summary,
                'consecutive_failures' => $status === ServiceStatus::Ok ? 0 : 3,
                'last_run_at' => $now->subSeconds(30),
            ]);
        }
    }

    private function settings(Workspace $workspace, CarbonImmutable $now): void
    {
        $workspace->channels()->create([
            'type' => 'mail', 'name' => 'Operations mail', 'config' => ['addresses' => ['operations@example.com', 'dana@example.com']],
            'last_delivered_at' => $now->subMinutes(139),
        ]);
        $workspace->channels()->create([
            'type' => 'webhook', 'name' => 'On call webhook', 'minimum_severity' => Severity::Critical, 'is_escalation' => true,
            'config' => ['url' => 'https://hooks.example.com/on-call', 'secret' => Str::random(32)],
            'last_delivered_at' => $now->subMinutes(24),
        ]);
        $workspace->channels()->create([
            'type' => 'nextcloud_talk', 'name' => 'Team chat', 'is_enabled' => false,
            'config' => ['baseUrl' => 'https://cloud.example.com', 'roomToken' => 'k3v9x2ab', 'botSecret' => Str::random(32)],
            'last_error' => 'The receiver answered with status 404.',
        ]);
        $workspace->exports()->create([
            'type' => 'zabbix', 'name' => 'Company Zabbix', 'last_read_at' => $now->subSeconds(35), 'summarized_at' => $now->subSeconds(12),
            'config' => ['includeServices' => true, 'includeQueues' => true, 'includeRequests' => true],
            ...AccessToken::generate()->columns(),
        ]);
    }
}
