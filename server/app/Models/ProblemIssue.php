<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProblemIssue extends Model
{
    protected $guarded = [];

    /** @return BelongsTo<Problem, $this> */
    public function problem(): BelongsTo
    {
        return $this->belongsTo(Problem::class);
    }

    /** @return BelongsTo<IssueConnection, $this> */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(IssueConnection::class, 'issue_connection_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_open' => 'boolean',
            'last_commented_at' => 'immutable_datetime',
            'synced_at' => 'immutable_datetime',
        ];
    }
}
