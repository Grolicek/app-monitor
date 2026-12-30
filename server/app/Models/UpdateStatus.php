<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The one row that holds what the updater of the host reported last.
 */
class UpdateStatus extends Model
{
    public $incrementing = false;

    protected $table = 'update_status';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'seen_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'checked_at' => 'immutable_datetime',
            'asked_check_at' => 'immutable_datetime',
        ];
    }
}
