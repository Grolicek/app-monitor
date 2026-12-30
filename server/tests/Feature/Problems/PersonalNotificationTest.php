<?php

declare(strict_types=1);

namespace Tests\Feature\Problems;

use App\Core\Contracts\ProblemRecorder;
use App\Core\Enums\DeliveryStatus;
use App\Core\Enums\MemberRole;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\Severity;
use App\Core\Events\IssueFloodStarted;
use App\Models\Environment;
use App\Models\Membership;
use App\Models\NotificationDelivery;
use App\Models\Problem;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Modules\Account\Actions\MemberManager;
use App\Modules\Account\Support\MemberChange;
use App\Modules\Problems\Notifications\DeliverNotification;
use App\Modules\Problems\Notifications\DigestPlanner;
use App\Modules\Problems\ProblemActions;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Mailer\Exception\TransportException;

require_once __DIR__.'/helpers.php';

beforeEach(function (): void {
    startOn();
    $this->environment = environment();
    $this->mails = [];
    $this->refused = [];
    Event::listen(MessageSending::class, function (MessageSending $event): void {
        $addresses = array_map(fn ($address): string => $address->getAddress(), $event->message->getTo());

        if (array_intersect($addresses, $this->refused) !== []) {
            throw new TransportException('Refused', 550);
        }

        foreach ($addresses as $address) {
            $this->mails[] = "{$address} {$event->message->getSubject()}";
        }
    });
    $this->receivers = fn (): array => array_map(fn (string $mail): string => explode(' ', $mail)[0], $this->mails);
    $this->critical = fn (?Environment $environment = null, string $key = 'one'): Problem => record($environment ?? $this->environment, report(ProblemKind::Health, Severity::Critical, $key));
    $this->mailChannel = fn (array $addresses, array $changes = []) => channelFor($this->environment, ['type' => 'mail', 'config' => ['addresses' => $addresses], ...$changes]);
});

/**
 * @param  array<string, mixed>  $membership
 * @param  array<string, mixed>  $user
 */
function reader(Environment $environment, string $email, array $membership = [], array $user = []): Membership
{
    return Membership::query()->create([
        'workspace_id' => $environment->project->workspace_id,
        'user_id' => User::factory()->create(['email' => $email, ...$user])->id,
        'role' => MemberRole::Viewer,
        'is_notified' => true,
        ...$membership,
    ])->refresh();
}

it('is off until somebody turns it on', function (): void {
    reader($this->environment, 'quiet@example.com', ['is_notified' => Membership::query()->make()->is_notified]);
    ($this->critical)();
    plan($this->environment);

    expect($this->mails)->toBe([])->and(NotificationDelivery::query()->count())->toBe(0);
});

it('writes to each person about a critical problem and its end in the own language', function (): void {
    reader($this->environment, 'en@example.com');
    reader($this->environment, 'sk@example.com', user: ['locale' => 'sk']);
    $problem = ($this->critical)();
    plan($this->environment);
    plan($this->environment);
    app(ProblemRecorder::class)->clear($this->environment, $problem->fingerprint);

    expect(array_map(fn (string $mail): string => implode(' ', array_slice(explode(' ', str_replace(':', '', $mail)), 0, 2)), $this->mails))->toBe([
        'en@example.com '.explode(' ', __('notifications.reason.opened'))[0],
        'sk@example.com '.explode(' ', __('notifications.reason.opened', locale: 'sk'))[0],
        'en@example.com '.explode(' ', __('notifications.reason.resolved'))[0],
        'sk@example.com '.explode(' ', __('notifications.reason.resolved', locale: 'sk'))[0],
    ])->and($problem->activities()->where('type', 'notified')->exists())->toBeFalse();
});

it('respects the projects, the severity and the access of a person', function (): void {
    $other = Project::factory()->for($this->environment->project->workspace)->create();
    reader($this->environment, 'chosen@example.com', ['is_notified_of_all_projects' => false])->notificationProjects()->attach($this->environment->project_id);
    reader($this->environment, 'other-chosen@example.com', ['is_notified_of_all_projects' => false])->notificationProjects()->attach($other->id);
    reader($this->environment, 'sees@example.com', ['sees_all_projects' => false])->projects()->attach($this->environment->project_id);
    reader($this->environment, 'sees-other@example.com', ['sees_all_projects' => false])->projects()->attach($other->id);
    reader($this->environment, 'critical@example.com', ['notified_severity' => 'critical']);
    reader($this->environment, 'blocked@example.com', ['blocked_at' => now()]);
    reader($this->environment, 'pending@example.com', ['invited_at' => now()]);
    reader($this->environment, 'unconfirmed@example.com', user: ['email_verified_at' => null]);
    reader(environment(), 'stranger@example.com');
    ($this->critical)();
    plan($this->environment);

    expect(($this->receivers)())->toBe(['chosen@example.com', 'sees@example.com', 'critical@example.com']);
});

it('follows the rules of channels for warnings, staging, quiet time, mutes, observe mode and the demo', function (string $case): void {
    reader($this->environment, 'a@example.com');
    $environment = $this->environment;

    match ($case) {
        'staging' => $environment->update(['is_production' => false]),
        'quiet' => $environment->update(['quiet_until' => now()->addHour()]),
        'observed' => $environment->project->update(['observe_only' => true]),
        default => null,
    };
    $problem = $case === 'warning' ? record($environment, report()) : ($this->critical)();

    if ($case === 'muted') {
        app(ProblemActions::class)->mute($problem, User::factory()->create());
    }

    if ($case === 'demo') {
        Queue::fake();
        plan($environment);
        $environment->project->workspace->update(['settings' => [Workspace::DEMO_MARK => true]]);
        Queue::pushed(DeliverNotification::class)->each(fn (DeliverNotification $job) => app()->call([$job, 'handle']));
    } else {
        plan($environment);
    }

    expect($this->mails)->toBe([]);
})->with(['warning', 'staging', 'quiet', 'observed', 'muted', 'demo']);

it('hides a dependent problem and leaves the escalation to channels', function (): void {
    reader($this->environment, 'a@example.com');
    ($this->mailChannel)(['a@example.com'], ['is_escalation' => true]);
    $parent = ($this->critical)();
    Problem::query()->whereKey(($this->critical)(key: 'two')->id)->update(['parent_id' => $parent->id]);
    plan($this->environment);
    expect($this->mails)->toHaveCount(1);

    minutesPass(31);
    plan($this->environment);
    expect($this->mails)->toHaveCount(2)
        ->and(NotificationDelivery::query()->where('reason', 'escalated')->sole()->membership_id)->toBeNull();
});

it('reminds a person once a day', function (): void {
    reader($this->environment, 'a@example.com');
    ($this->critical)();
    plan($this->environment);
    minutesPass(24 * 60);
    plan($this->environment);
    plan($this->environment);

    expect($this->mails)->toHaveCount(2);
});

it('sends nothing planned to a person who lost the right to read it', function (string $case): void {
    Queue::fake();
    $member = reader($this->environment, 'a@example.com');
    ($this->critical)();
    plan($this->environment);
    $change = fn (MemberChange $change) => app(MemberManager::class)->change($member, $change);

    match ($case) {
        'blocked' => $change(new MemberChange(isBlocked: true)),
        'lost project' => $change(new MemberChange(changesProjects: true, projectIds: [])),
        'turned off' => $change(new MemberChange(notifications: ['isEnabled' => false])),
        'unconfirmed' => $member->user->forceFill(['email_verified_at' => null])->save(),
        'pending' => $member->update(['invited_at' => now()]),
        'removed' => $member->delete(),
        default => null,
    };
    Queue::pushed(DeliverNotification::class)->each(fn (DeliverNotification $job) => app()->call([$job, 'handle']));

    expect($this->mails)->toHaveCount($case === 'nothing' ? 1 : 0);
})->with(['nothing', 'blocked', 'lost project', 'turned off', 'unconfirmed', 'pending', 'removed']);

it('writes once to an address that a mail channel already reaches', function (): void {
    reader($this->environment, 'a@example.com');
    reader($this->environment, 'b@example.com');
    ($this->mailChannel)(['A@example.com', 'team@example.com']);
    ($this->critical)();
    plan($this->environment);

    expect(($this->receivers)())->toEqualCanonicalizing(['A@example.com', 'team@example.com', 'b@example.com']);
});

it('writes to the person after the mail channel failed for good', function (bool $hasSecondChannel): void {
    reader($this->environment, 'a@example.com');
    ($this->mailChannel)(['a@example.com', 'gone@example.com']);

    if ($hasSecondChannel) {
        ($this->mailChannel)(['a@example.com']);
    }

    $this->refused = ['gone@example.com'];
    ($this->critical)();
    plan($this->environment);

    expect(($this->receivers)())->toBe(['a@example.com']);
})->with([false, true]);

it('keeps the others going when one address fails', function (): void {
    $this->refused = ['gone@example.com'];
    reader($this->environment, 'gone@example.com');
    reader($this->environment, 'a@example.com');
    $channel = ($this->mailChannel)(['team@example.com']);
    ($this->critical)();
    plan($this->environment);

    expect(($this->receivers)())->toBe(['team@example.com', 'a@example.com'])
        ->and(NotificationDelivery::query()->where('status', DeliveryStatus::Failed)->sole()->error)->not->toBeNull()
        ->and($channel->refresh()->last_error)->toBeNull();
});

it('collects the open problems of each person into one summary', function (): void {
    startOn('2026-03-04 08:00:00');
    $second = Environment::factory()->for(Project::factory()->for($this->environment->project->workspace)->create())->create();
    reader($this->environment, 'all@example.com', user: ['locale' => 'sk']);
    reader($this->environment, 'critical@example.com', ['notified_severity' => 'critical']);
    reader($this->environment, 'one@example.com', ['sees_all_projects' => false])->projects()->attach($second->project_id);
    reader($this->environment, 'none@example.com', ['sees_all_projects' => false]);
    ($this->mailChannel)(['one@example.com', 'all@example.com'], ['project_ids' => [$second->project_id]]);
    record($this->environment, report(key: 'one'));
    record($second, report(key: 'two'));
    app(DigestPlanner::class)->plan();
    cache()->flush();
    app(DigestPlanner::class)->plan();

    expect(($this->receivers)())->toBe(['one@example.com', 'all@example.com', 'all@example.com'])
        ->and($this->mails[0])->toContain(trans_choice('notifications.digest.title', 1))
        ->and($this->mails[2])->toContain(trans_choice('notifications.digest.title', 2, locale: 'sk'));
});

it('leaves a lost project out of a summary that is already planned', function (): void {
    startOn('2026-03-04 08:00:00');
    Queue::fake();
    $second = Environment::factory()->for(Project::factory()->for($this->environment->project->workspace)->create())->create();
    $member = reader($this->environment, 'a@example.com');
    record($this->environment, report(key: 'one'));
    record($second, report(key: 'two'));
    app(DigestPlanner::class)->plan();
    app(MemberManager::class)->change($member, new MemberChange(changesProjects: true, projectIds: [$second->project_id]));
    Queue::pushed(DeliverNotification::class)->each(fn (DeliverNotification $job) => app()->call([$job, 'handle']));

    expect($this->mails)->toHaveCount(1)->and($this->mails[0])->toContain(trans_choice('notifications.digest.title', 1));
});

it('names a flood of issues to the people of the project', function (): void {
    reader($this->environment, 'a@example.com');
    reader($this->environment, 'b@example.com', ['sees_all_projects' => false]);
    event(new IssueFloodStarted($this->environment->project, 5));
    event(new IssueFloodStarted($this->environment->project, 5));

    expect(($this->receivers)())->toBe(['a@example.com']);
});
