<?php

declare(strict_types=1);

use App\Core\Enums\NotificationReason;
use App\Core\Enums\ProblemState;
use App\Core\Enums\Severity;
use App\Models\Channel;
use App\Models\NotificationDelivery;
use App\Models\Problem;
use App\Models\Workspace;
use App\Modules\Checks\Jobs\RunCheck;
use App\Modules\Export\Jobs\PushSummary;
use App\Modules\Issues\Jobs\SyncIssues;
use App\Modules\Problems\Notifications\DeliverNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Api\Office;

/** A small workspace with everything that would send something. */
function talkativeOffice(string $slug, bool $isDemo): Office
{
    $office = Office::open($slug);
    $office->workspace->update(['settings' => $isDemo ? [Workspace::DEMO_MARK => true] : []]);
    $office->project->update(['observe_only' => false]);
    $office->project->issueConnection()->create(['type' => 'gitlab', 'config' => [
        'baseUrl' => 'https://gitlab.example.com', 'project' => 'shop/web', 'token' => 'x', 'fixRef' => 'main', 'fixTriggerToken' => 'x',
    ]]);
    $office->environment->update(['is_production' => true]);
    $office->environment->checks()->create(['type' => 'http', 'name' => 'Home', 'config' => ['url' => 'https://example.com']]);
    $office->environment->services()->create([
        'name' => 'Worker', 'slug' => 'worker', 'kind' => 'worker', 'expected_every_seconds' => 60, 'last_seen_at' => now()->subHour(),
    ]);
    $office->workspace->channels()->create(['type' => 'mail', 'name' => 'Mail', 'config' => ['addresses' => ['a@example.com']]]);
    $office->workspace->exports()->create([
        'type' => 'zabbix', 'name' => 'Zabbix', 'config' => ['pushHost' => 'zabbix.example.com', 'pushHostName' => 'monitor'],
        'token_hash' => hash('sha256', $slug), 'token_hint' => 'hint',
    ]);

    return $office;
}

beforeEach(function () {
    $this->travelTo('2026-05-05 08:30:00');
    Http::preventStrayRequests();
    Mail::fake();
});

it('evaluates, checks and summarises every workspace but the demo', function () {
    Queue::fake();
    $demo = talkativeOffice('demo', true);
    $real = talkativeOffice('real', false);
    $old = Problem::factory()->for($demo->environment)->create(['last_seen_at' => now()->subYear(), 'opened_at' => now()->subYear()]);

    foreach (['problems:evaluate', 'checks:run', 'exports:summarize', 'issues:sync'] as $command) {
        $this->artisan($command)->assertSuccessful();
    }

    expect(Problem::query()->where('environment_id', $demo->environment->id)->sole()->only(['id', 'state']))->toBe(['id' => $old->id, 'state' => ProblemState::Open])
        ->and(Problem::query()->where('environment_id', $real->environment->id)->count())->toBe(1)
        ->and(Channel::query()->whereIn('id', NotificationDelivery::query()->pluck('channel_id'))->pluck('workspace_id')->all())->toBe([$real->workspace->id])
        ->and(Queue::pushed(RunCheck::class)->pluck('checkId')->all())->toBe([$real->environment->checks()->value('id')])
        ->and($demo->workspace->exports()->sole()->summary)->not->toBeNull();
    Queue::assertPushedTimes(PushSummary::class, 1);
    Queue::assertPushedTimes(SyncIssues::class, 1);
});

it('sends nothing when somebody tries the buttons of the demo', function () {
    $demo = talkativeOffice('demo', true);
    $this->actingAs($demo->user);
    $problem = Problem::factory()->for($demo->environment)->create(['severity' => Severity::Critical, 'occurrences' => 9, 'alerted_at' => now()]);
    $channel = $demo->workspace->channels()->sole();
    NotificationDelivery::query()->create([
        'channel_id' => $channel->id, 'problem_id' => $problem->id, 'episode' => 1, 'reason' => NotificationReason::Opened, 'dedupe_key' => 'earlier', 'status' => 'delivered',
    ]);

    foreach (['acknowledge', 'resolve', 'reopen', 'mute', 'unmute'] as $action) {
        $this->postJson($demo->url("problems/{$problem->id}/{$action}"))->assertOk();
    }

    $sentence = 'The demo workspace sends nothing.';
    $this->postJson($demo->url("problems/{$problem->id}/issue"))->assertJsonPath('errors.issue.0', $sentence);
    $this->postJson($demo->url("problems/{$problem->id}/fix"))->assertJsonPath('errors.fix.0', $sentence);
    $this->postJson($demo->url("channels/{$channel->id}/test"))->assertJsonPath('errors.channel.0', $sentence);

    expect(NotificationDelivery::query()->count())->toBe(1);
    Mail::assertNothingOutgoing();
    Http::assertNothingSent();
});

it('drops a message that is already planned for the demo', function () {
    $demo = talkativeOffice('demo', true);
    $problem = Problem::factory()->for($demo->environment)->create(['severity' => Severity::Critical])->refresh();
    $delivery = NotificationDelivery::query()->create([
        'channel_id' => $demo->workspace->channels()->sole()->id, 'problem_id' => $problem->id, 'episode' => $problem->episode,
        'reason' => NotificationReason::Opened, 'dedupe_key' => 'planned', 'status' => 'pending',
    ]);

    app()->call([new DeliverNotification('planned'), 'handle']);

    expect($delivery->fresh()->status->value)->toBe('skipped');
    Mail::assertNothingOutgoing();
});
