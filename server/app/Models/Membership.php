<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Enums\MemberRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Membership extends Model
{
    protected $guarded = [];

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * An invitation gives no access until the person accepts it.
     */
    public function isPending(): bool
    {
        return $this->invited_at !== null || $this->user->isPending();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'role' => MemberRole::class,
            'invited_at' => 'immutable_datetime',
        ];
    }
}
