<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Core\Enums\Severity;
use App\Models\Environment;
use App\Models\Problem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Problem> */
final class ProblemFactory extends Factory
{
    protected $model = Problem::class;

    public function definition(): array
    {
        return [
            'environment_id' => Environment::factory(),
            'kind' => ProblemKind::Exception,
            'fingerprint' => fake()->unique()->sha1(),
            'title' => fake()->sentence(),
            'severity' => Severity::Warning,
            'state' => ProblemState::Open,
            'first_seen_at' => now(),
            'last_seen_at' => now(),
            'opened_at' => now(),
        ];
    }
}
