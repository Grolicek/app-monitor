<?php

declare(strict_types=1);

namespace App\Modules\Problems\Notifications;

use App\Core\Data\ProblemMessage;
use App\Core\Enums\DeliveryStatus;
use App\Core\Enums\NotificationReason;
use App\Models\Channel;
use App\Models\Membership;
use App\Models\NotificationDelivery;
use App\Models\Problem;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stores each delivery once under its dedupe key and hands it to the queue after the commit.
 */
final readonly class DeliveryPlanner
{
    private const int LOST_AFTER_MINUTES = 2;

    private const int KILLED_AFTER_MINUTES = 5;

    private const int RETRY_LOST_AFTER_MINUTES = 120;

    private const int REQUEUED_AT_ONCE = 500;

    public function __construct(private Dispatcher $queue) {}

    public function forProblem(Channel|Membership $receiver, Problem $problem, NotificationReason $reason, string $suffix = '', bool $isStandIn = false): bool
    {
        return $this->store([
            ...$this->receiver($receiver),
            'problem_id' => $problem->id,
            'episode' => $problem->episode,
            'reason' => $reason->value,
            'dedupe_key' => "problem:{$problem->id}:{$problem->episode}:{$reason->value}{$suffix}:{$this->keyOf($receiver)}",
            'status' => $this->firstStatus($isStandIn),
        ]);
    }

    public function forMessage(Channel $channel, ProblemMessage $message, string $key): bool
    {
        return $this->store([
            'channel_id' => $channel->id,
            'reason' => $message->reason->value,
            'dedupe_key' => "{$key}:{$channel->id}",
            'status' => DeliveryStatus::Pending->value,
            'message' => json_encode(MessageCodec::encode($message), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
        ]);
    }

    /**
     * @param  array<string, mixed>  $plan  What PersonalMessages needs to write the mail later.
     */
    public function forMember(Membership $member, NotificationReason $reason, array $plan, string $key, bool $isStandIn): bool
    {
        return $this->store([
            ...$this->receiver($member),
            'reason' => $reason->value,
            'dedupe_key' => "{$key}:{$this->keyOf($member)}",
            'status' => $this->firstStatus($isStandIn),
            'message' => json_encode($plan, JSON_THROW_ON_ERROR),
        ]);
    }

    /**
     * Writes to the members who relied on a mail channel for the same message, unless another channel reaches them.
     */
    public function replaceFailed(NotificationDelivery $failed): void
    {
        $channel = $failed->channel;

        if ($channel === null || SharedAddresses::of($channel) === []) {
            return;
        }

        $key = Str::beforeLast($failed->dedupe_key, ':');
        $others = Channel::query()->where('workspace_id', $channel->workspace_id)->whereKeyNot($channel->id)->get()->keyBy('id');
        $working = NotificationDelivery::query()
            ->whereIn('dedupe_key', $others->map(fn (Channel $other): string => "{$key}:{$this->keyOf($other)}")->values())
            ->whereIn('status', [DeliveryStatus::Pending, DeliveryStatus::Sending, DeliveryStatus::Delivered])
            ->pluck('channel_id')
            ->all();
        $workingChannels = $others->only($working)->values()->toBase();
        $members = Membership::query()
            ->with('user')
            ->where('workspace_id', $channel->workspace_id)
            ->whereHas('user', fn (Builder $user) => $user->whereIn('email', SharedAddresses::of($channel)))
            ->get();

        foreach ($members as $member) {
            if (! SharedAddresses::reach($workingChannels, $member)) {
                $this->sendStandIn("{$key}:{$this->keyOf($member)}");
            }
        }
    }

    /**
     * Remember that there was nothing to send, so the same key stays silent later.
     */
    public function skip(Channel|Membership $receiver, NotificationReason $reason, string $key): void
    {
        $this->store([
            ...$this->receiver($receiver),
            'reason' => $reason->value,
            'dedupe_key' => "{$key}:{$this->keyOf($receiver)}",
            'status' => DeliveryStatus::Skipped->value,
        ]);
    }

    /**
     * Queue the deliveries whose job was lost. A delivery that its queue only reaches late is claimed by one of the jobs,
     * and the pause between two attempts doubles, so a stopped worker does not find a pile of jobs.
     */
    public function requeueLost(): void
    {
        $lost = NotificationDelivery::query()
            ->where('created_at', '>', now()->subDay())
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $never) => $never
                    ->where('status', DeliveryStatus::Pending)
                    ->whereNull('error')
                    ->where('updated_at', '<=', now()->subMinutes(self::LOST_AFTER_MINUTES)))
                ->orWhere(fn (Builder $retried) => $retried
                    ->where('status', DeliveryStatus::Pending)
                    ->where('updated_at', '<=', now()->subMinutes(self::RETRY_LOST_AFTER_MINUTES)))
                ->orWhere(fn (Builder $killed) => $killed
                    ->where('status', DeliveryStatus::Sending)
                    ->where('updated_at', '<=', now()->subMinutes(self::KILLED_AFTER_MINUTES))))
            ->whereRaw('cast(? as timestamptz) - updated_at >= updated_at - created_at', [now()->toIso8601String()])
            ->orderBy('id')
            ->limit(self::REQUEUED_AT_ONCE)
            ->get(['id', 'dedupe_key', 'status', 'updated_at']);

        foreach ($lost as $delivery) {
            $isStillLost = NotificationDelivery::query()
                ->whereKey($delivery->id)
                ->where('status', $delivery->status)
                ->where('updated_at', $delivery->updated_at)
                ->update(['status' => DeliveryStatus::Pending]) === 1;

            if ($isStillLost) {
                rescue(fn () => $this->queue->dispatch(new DeliverNotification($delivery->dedupe_key)));
            }
        }
    }

    private function sendStandIn(string $dedupeKey): void
    {
        $isFirst = NotificationDelivery::query()
            ->where('dedupe_key', $dedupeKey)
            ->where('status', DeliveryStatus::Skipped)
            ->update(['status' => DeliveryStatus::Pending]) === 1;

        if ($isFirst) {
            rescue(fn () => $this->queue->dispatch(new DeliverNotification($dedupeKey)));
        }
    }

    /** @return array<string, int> */
    private function receiver(Channel|Membership $receiver): array
    {
        return [$receiver instanceof Channel ? 'channel_id' : 'membership_id' => $receiver->id];
    }

    private function keyOf(Channel|Membership $receiver): string
    {
        return $receiver instanceof Channel ? (string) $receiver->id : "member-{$receiver->id}";
    }

    /**
     * A stand in stays silent, because a mail channel carries the message to the same address.
     */
    private function firstStatus(bool $isStandIn): string
    {
        return ($isStandIn ? DeliveryStatus::Skipped : DeliveryStatus::Pending)->value;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function store(array $row): bool
    {
        $isNew = NotificationDelivery::query()->insertOrIgnore([
            ...$row,
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;

        if ($isNew && $row['status'] === DeliveryStatus::Pending->value) {
            $dedupeKey = $row['dedupe_key'];

            DB::afterCommit(function () use ($dedupeKey): void {
                rescue(fn () => $this->queue->dispatch(new DeliverNotification($dedupeKey)));
            });
        }

        return $isNew;
    }
}
