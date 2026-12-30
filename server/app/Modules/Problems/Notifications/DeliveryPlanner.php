<?php

declare(strict_types=1);

namespace App\Modules\Problems\Notifications;

use App\Core\Data\ProblemMessage;
use App\Core\Enums\DeliveryStatus;
use App\Core\Enums\NotificationReason;
use App\Models\Channel;
use App\Models\NotificationDelivery;
use App\Models\Problem;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\DB;

/**
 * Stores each delivery once under its dedupe key and hands it to the queue after the commit.
 */
final readonly class DeliveryPlanner
{
    public function __construct(private Dispatcher $queue) {}

    public function forProblem(Channel $channel, Problem $problem, NotificationReason $reason, string $suffix = ''): bool
    {
        return $this->store([
            'channel_id' => $channel->id,
            'problem_id' => $problem->id,
            'episode' => $problem->episode,
            'reason' => $reason->value,
            'dedupe_key' => "problem:{$problem->id}:{$problem->episode}:{$reason->value}{$suffix}:{$channel->id}",
            'status' => DeliveryStatus::Pending->value,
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
     * Remember that there was nothing to send, so the same key stays silent later.
     */
    public function skip(Channel $channel, NotificationReason $reason, string $key): void
    {
        $this->store([
            'channel_id' => $channel->id,
            'reason' => $reason->value,
            'dedupe_key' => "{$key}:{$channel->id}",
            'status' => DeliveryStatus::Skipped->value,
        ]);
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
