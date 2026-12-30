<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Core\Enums\Severity;
use Database\Factories\ProblemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Problem extends Model
{
    /** @use HasFactory<ProblemFactory> */
    use HasFactory;

    protected $guarded = [];

    /** @return BelongsTo<Environment, $this> */
    public function environment(): BelongsTo
    {
        return $this->belongsTo(Environment::class);
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<Problem, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Problem::class, 'parent_id');
    }

    /** @return HasMany<Problem, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(Problem::class, 'parent_id');
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<ProblemActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(ProblemActivity::class);
    }

    /** @return HasOne<ProblemIssue, $this> */
    public function issue(): HasOne
    {
        return $this->hasOne(ProblemIssue::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => ProblemKind::class,
            'severity' => Severity::class,
            'state' => ProblemState::class,
            'context' => 'array',
            'first_seen_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'opened_at' => 'immutable_datetime',
            'acknowledged_at' => 'immutable_datetime',
            'muted_until' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'escalated_at' => 'immutable_datetime',
            'last_notified_at' => 'immutable_datetime',
            'stays_muted' => 'boolean',
            'alerted_at' => 'immutable_datetime',
            'notify_after' => 'immutable_datetime',
        ];
    }
}
