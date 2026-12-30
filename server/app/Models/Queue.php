<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Queue extends Model
{
    protected $guarded = [];

    /** @return BelongsTo<Environment, $this> */
    public function environment(): BelongsTo
    {
        return $this->belongsTo(Environment::class);
    }

    /** @return HasMany<QueueSample, $this> */
    public function samples(): HasMany
    {
        return $this->hasMany(QueueSample::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'measured_at' => 'immutable_datetime',
            'last_heartbeat_at' => 'immutable_datetime',
        ];
    }
}
