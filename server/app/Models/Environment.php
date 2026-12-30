<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\EnvironmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Environment extends Model
{
    /** @use HasFactory<EnvironmentFactory> */
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    protected $hidden = ['token_hash'];

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return HasMany<Service, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /** @return HasMany<Event, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /** @return HasMany<Queue, $this> */
    public function queues(): HasMany
    {
        return $this->hasMany(Queue::class);
    }

    /** @return HasMany<ScheduledTask, $this> */
    public function scheduledTasks(): HasMany
    {
        return $this->hasMany(ScheduledTask::class);
    }

    /** @return HasMany<Release, $this> */
    public function releases(): HasMany
    {
        return $this->hasMany(Release::class);
    }

    /** @return HasMany<Check, $this> */
    public function checks(): HasMany
    {
        return $this->hasMany(Check::class);
    }

    /** @return HasMany<Problem, $this> */
    public function problems(): HasMany
    {
        return $this->hasMany(Problem::class);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function limit(string $key): int|float
    {
        return $this->limits[$key] ?? config("monitor.limits.{$key}");
    }

    public function isQuiet(): bool
    {
        return $this->quiet_until?->isFuture() ?? false;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_production' => 'boolean',
            'limits' => 'array',
            'quiet_until' => 'immutable_datetime',
            'last_event_at' => 'immutable_datetime',
        ];
    }
}
