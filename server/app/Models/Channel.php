<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Enums\Severity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Channel extends Model
{
    protected $guarded = [];

    protected $hidden = ['config'];

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return HasMany<NotificationDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'config' => 'encrypted:array',
            'minimum_severity' => Severity::class,
            'project_ids' => 'array',
            'is_escalation' => 'boolean',
            'is_enabled' => 'boolean',
            'last_delivered_at' => 'immutable_datetime',
        ];
    }
}
