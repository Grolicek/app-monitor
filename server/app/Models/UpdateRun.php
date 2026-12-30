<?php

declare(strict_types=1);

namespace App\Models;

use App\Modules\Updates\Enums\RunStatus;
use App\Modules\Updates\Enums\RunStep;
use App\Modules\Updates\Enums\RunTrigger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class UpdateRun extends Model
{
    protected $guarded = [];

    /** @param  Builder<$this>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', RunStatus::OPEN);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => RunStatus::class,
            'step' => RunStep::class,
            'trigger' => RunTrigger::class,
            'backup_bytes' => 'integer',
            'is_abandoned' => 'boolean',
            'reported_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }
}
