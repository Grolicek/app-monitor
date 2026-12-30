<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Export extends Model
{
    protected $guarded = [];

    protected $hidden = ['token_hash'];

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'config' => 'array',
            'summary' => 'array',
            'is_enabled' => 'boolean',
            'summarized_at' => 'immutable_datetime',
            'last_read_at' => 'immutable_datetime',
        ];
    }
}
