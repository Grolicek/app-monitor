<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Enums\ServiceStatus;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory;

    protected $guarded = [];

    /** @return BelongsTo<Environment, $this> */
    public function environment(): BelongsTo
    {
        return $this->belongsTo(Environment::class);
    }

    /** @return HasMany<Problem, $this> */
    public function problems(): HasMany
    {
        return $this->hasMany(Problem::class);
    }

    /** @return BelongsToMany<Service, $this> */
    public function dependencies(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'service_dependencies', 'service_id', 'depends_on_id');
    }

    /** @return BelongsToMany<Service, $this> */
    public function dependents(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'service_dependencies', 'depends_on_id', 'service_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ServiceStatus::class,
            'status_since' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'health' => 'array',
            'quiet_until' => 'immutable_datetime',
        ];
    }
}
