<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    /**
     * The database deletes environments only together with the row, so a hidden project hides them itself.
     */
    protected static function booted(): void
    {
        static::deleting(function (Project $project): void {
            if (! $project->isForceDeleting()) {
                $project->environments()->get()->each(fn (Environment $environment) => $environment->delete());
            }
        });
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return HasMany<Environment, $this> */
    public function environments(): HasMany
    {
        return $this->hasMany(Environment::class);
    }

    /** @return HasOne<IssueConnection, $this> */
    public function issueConnection(): HasOne
    {
        return $this->hasOne(IssueConnection::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'observe_only' => 'boolean',
            'settings' => 'array',
        ];
    }
}
