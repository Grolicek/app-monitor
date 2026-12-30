<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Enums\ProblemActivityType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProblemActivity extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return BelongsTo<Problem, $this> */
    public function problem(): BelongsTo
    {
        return $this->belongsTo(Problem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => ProblemActivityType::class,
            'data' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
