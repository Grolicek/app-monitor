<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Enums\DeliveryStatus;
use App\Core\Enums\NotificationReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationDelivery extends Model
{
    protected $guarded = [];

    /**
     * A delivery goes either to a channel or to one member.
     *
     * @return BelongsTo<Membership, $this>
     */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    /** @return BelongsTo<Channel, $this> */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    /** @return BelongsTo<Problem, $this> */
    public function problem(): BelongsTo
    {
        return $this->belongsTo(Problem::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'reason' => NotificationReason::class,
            'delivered_at' => 'immutable_datetime',
            'status' => DeliveryStatus::class,
            'message' => 'array',
        ];
    }
}
