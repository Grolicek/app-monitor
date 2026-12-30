<?php

declare(strict_types=1);

namespace App\Modules\Problems\Evaluation;

use App\Models\Environment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $environment_id
 * @property int $exception_event_id
 * @property string|null $exception_snapshot
 * @property int $failed_job_event_id
 * @property string|null $failed_job_snapshot
 * @property CarbonImmutable|null $evaluated_at
 * @property CarbonImmutable|null $resumed_at
 */
final class EvaluationState extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'environment_id';

    protected $guarded = [];

    public static function of(Environment $environment): self
    {
        self::query()->insertOrIgnore(['environment_id' => $environment->id]);

        return self::query()->findOrFail($environment->id);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'evaluated_at' => 'immutable_datetime',
            'resumed_at' => 'immutable_datetime',
        ];
    }
}
