<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The one row that remembers how far the guided setup is. What is done is never stored, because the settings tell it.
 */
class SetupState extends Model
{
    public $incrementing = false;

    protected $table = 'setup_state';

    protected $guarded = [];

    protected $hidden = ['code_digest'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'skipped_steps' => 'array',
            'finished_at' => 'immutable_datetime',
        ];
    }
}
