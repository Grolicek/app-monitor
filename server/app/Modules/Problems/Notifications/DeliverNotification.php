<?php

declare(strict_types=1);

namespace App\Modules\Problems\Notifications;

use App\Core\Contracts\Channel as ChannelContract;
use App\Core\Data\ProblemMessage;
use App\Core\Enums\DeliveryStatus;
use App\Core\Enums\NotificationReason;
use App\Core\Enums\ProblemActivityType;
use App\Core\Enums\ProblemState;
use App\Core\ModuleRegistry;
use App\Models\NotificationDelivery;
use App\Models\Problem;
use App\Models\Workspace;
use App\Modules\Problems\Channels\DeliveryFailed;
use App\Modules\Problems\Channels\MailChannel;
use App\Modules\Problems\Recording\ProblemTransitions;
use Closure;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Traits\Localizable;
use InvalidArgumentException;
use Throwable;

final class DeliverNotification implements ShouldQueue
{
    use Localizable;
    use Queueable;

    private const array OPENING_REASONS = [
        NotificationReason::Opened,
        NotificationReason::Worsened,
        NotificationReason::Reopened,
    ];

    private const int WAIT_FOR_OPENING_SECONDS = 20;

    public int $tries = 6;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800, 3600];

    public function __construct(public readonly string $dedupeKey) {}

    public function handle(ModuleRegistry $modules, MessageBuilder $messages, ProblemTransitions $transitions, PersonalMessages $personal): void
    {
        $delivery = $this->delivery();

        if ($delivery === null || $delivery->status->isFinished()) {
            return;
        }

        if ($this->isOpeningOnItsWay($delivery)) {
            $this->release(self::WAIT_FOR_OPENING_SECONDS);

            return;
        }

        $isWanted = $this->isStillWanted($delivery);
        $personalMessage = $isWanted && $delivery->channel === null ? $personal->of($delivery) : null;

        if (! $isWanted || ($delivery->channel === null && $personalMessage === null)) {
            $delivery->update(['status' => DeliveryStatus::Skipped]);

            return;
        }

        if (! $this->claim($delivery)) {
            return;
        }

        $error = $this->withLocale(
            $personalMessage->locale ?? $this->workspace($delivery)->locale,
            fn (): ?string => $this->errorOf(fn () => $personalMessage === null
                ? $this->send($delivery, $modules, $messages)
                : $this->sendToMember($delivery, $modules, $personalMessage)),
        );

        if ($error !== null) {
            $delivery->update(['status' => DeliveryStatus::Pending, 'error' => $error]);
            $delivery->channel?->update(['last_error' => $error]);

            throw new DeliveryFailed($error);
        }

        $delivery->update(['status' => DeliveryStatus::Delivered, 'delivered_at' => now(), 'error' => null]);
        $delivery->channel?->update(['last_delivered_at' => now(), 'last_error' => null]);
        $this->note($delivery, $transitions, ProblemActivityType::Notified);
    }

    /**
     * Only one job sends a delivery. A claim that outlived its job belongs to a killed worker.
     */
    private function claim(NotificationDelivery $delivery): bool
    {
        $claimed = NotificationDelivery::query()
            ->whereKey($delivery->id)
            ->where(fn (Builder $free) => $free
                ->where('status', DeliveryStatus::Pending)
                ->orWhere(fn (Builder $abandoned) => $abandoned
                    ->where('status', DeliveryStatus::Sending)
                    ->where('updated_at', '<=', now()->subSeconds($this->timeout))))
            ->update(['status' => DeliveryStatus::Sending]);

        return $claimed === 1;
    }

    /**
     * @param  Closure(): void  $send
     */
    private function errorOf(Closure $send): ?string
    {
        try {
            $send();
        } catch (DeliveryFailed $exception) {
            return $exception->getMessage();
        } catch (Throwable $exception) {
            return __('The channel failed with :reason.', ['reason' => class_basename($exception)]);
        }

        return null;
    }

    public function failed(): void
    {
        $delivery = $this->delivery();

        if ($delivery === null || $delivery->status->isFinished()) {
            return;
        }

        $delivery->update(['status' => DeliveryStatus::Failed]);
        $this->note($delivery, app(ProblemTransitions::class), ProblemActivityType::NotificationFailed);
        app(DeliveryPlanner::class)->replaceFailed($delivery);
    }

    private function delivery(): ?NotificationDelivery
    {
        return NotificationDelivery::query()
            ->with(['channel.workspace', 'membership.workspace', 'membership.user', 'problem.environment.project.workspace', 'problem.service'])
            ->where('dedupe_key', $this->dedupeKey)
            ->first();
    }

    private function send(NotificationDelivery $delivery, ModuleRegistry $modules, MessageBuilder $messages): void
    {
        try {
            $channel = $modules->get(ChannelContract::class, $delivery->channel->type);
        } catch (InvalidArgumentException) {
            throw new DeliveryFailed(__('The type of this channel is not installed.'));
        }

        $channel->send($delivery->channel->config, $this->message($delivery, $messages));
    }

    private function sendToMember(NotificationDelivery $delivery, ModuleRegistry $modules, ProblemMessage $message): void
    {
        $modules->get(ChannelContract::class, MailChannel::key())->send(['addresses' => [$delivery->membership->user->email]], $message);
    }

    private function workspace(NotificationDelivery $delivery): Workspace
    {
        return ($delivery->channel ?? $delivery->membership)->workspace;
    }

    private function message(NotificationDelivery $delivery, MessageBuilder $messages): ProblemMessage
    {
        if ($delivery->problem !== null) {
            return $messages->forProblem($delivery->problem, $delivery->reason);
        }

        return MessageCodec::decode($delivery->message ?? throw new DeliveryFailed(__('The message is missing.')));
    }

    private function isStillWanted(NotificationDelivery $delivery): bool
    {
        if ($this->workspace($delivery)->isDemo() || $delivery->channel?->is_enabled === false) {
            return false;
        }

        $problem = $delivery->problem;

        if ($problem === null) {
            return $delivery->message !== null;
        }

        if ($problem->environment === null || $problem->episode !== $delivery->episode) {
            return false;
        }

        if ($delivery->reason === NotificationReason::Resolved) {
            return $problem->state === ProblemState::Resolved && $this->wasOpeningDelivered($delivery);
        }

        if (in_array($delivery->reason, self::OPENING_REASONS, true)) {
            return in_array($problem->state, [ProblemState::Open, ProblemState::Acknowledged], true);
        }

        return $problem->state === ProblemState::Open;
    }

    private function isOpeningOnItsWay(NotificationDelivery $delivery): bool
    {
        $isLastAttempt = $this->attempts() >= $this->tries;

        return $delivery->reason === NotificationReason::Resolved
            && ! $isLastAttempt
            && $this->openings($delivery)->where('status', DeliveryStatus::Sending)->exists();
    }

    private function wasOpeningDelivered(NotificationDelivery $delivery): bool
    {
        return $this->openings($delivery)->where('status', DeliveryStatus::Delivered)->exists();
    }

    /**
     * @return Builder<NotificationDelivery>
     */
    private function openings(NotificationDelivery $delivery): Builder
    {
        return NotificationDelivery::query()
            ->where('problem_id', $delivery->problem_id)
            ->where('episode', $delivery->episode)
            ->where('channel_id', $delivery->channel_id)
            ->where('membership_id', $delivery->membership_id)
            ->whereIn('reason', [...self::OPENING_REASONS, NotificationReason::Escalated, NotificationReason::Reminder]);
    }

    /**
     * The history of a problem is open to everybody who sees it, so it does not tell who receives personal mail.
     */
    private function note(NotificationDelivery $delivery, ProblemTransitions $transitions, ProblemActivityType $type): void
    {
        if (! $delivery->problem instanceof Problem || $delivery->channel === null) {
            return;
        }

        $transitions->note($delivery->problem, $type, null, array_filter([
            'reason' => $delivery->reason->value,
            'channel' => $delivery->channel->name,
            'error' => $delivery->error,
        ]));
    }
}
