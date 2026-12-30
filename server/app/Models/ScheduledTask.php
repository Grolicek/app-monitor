<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduledTask extends Model
{
    private const int SHORTEST_RUNNING_SECONDS = 3600;

    private const int USUAL_DURATIONS = 3;

    private const int MICROSECONDS_PER_SECOND = 1_000_000;

    protected $guarded = [];

    /** @return BelongsTo<Environment, $this> */
    public function environment(): BelongsTo
    {
        return $this->belongsTo(Environment::class);
    }

    public function isRunning(): bool
    {
        return $this->running_since?->addSeconds($this->longestRunningSeconds())->isFuture() ?? false;
    }

    /**
     * A run that started counts as running for three usual durations or one hour, whichever is longer.
     */
    public function longestRunningSeconds(): int
    {
        $usualSeconds = intdiv((int) $this->last_duration_us, self::MICROSECONDS_PER_SECOND);

        return max(self::SHORTEST_RUNNING_SECONDS, self::USUAL_DURATIONS * $usualSeconds);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'last_run_at' => 'immutable_datetime',
            'next_due_at' => 'immutable_datetime',
            'listed_at' => 'immutable_datetime',
            'running_since' => 'immutable_datetime',
            'last_started_at' => 'immutable_datetime',
        ];
    }
}
