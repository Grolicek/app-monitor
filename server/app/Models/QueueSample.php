<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QueueSample extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return BelongsTo<Queue, $this> */
    public function queue(): BelongsTo
    {
        return $this->belongsTo(Queue::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'measured_at' => 'immutable_datetime',
        ];
    }
}
