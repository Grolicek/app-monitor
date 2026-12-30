<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Enums\EventType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MetricBucket extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return BelongsTo<Environment, $this> */
    public function environment(): BelongsTo
    {
        return $this->belongsTo(Environment::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => EventType::class,
            'starts_at' => 'immutable_datetime',
            'histogram' => 'array',
        ];
    }
}
