<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Environment;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Environment> */
final class EnvironmentFactory extends Factory
{
    protected $model = Environment::class;

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'name' => 'Production',
            'slug' => 'production',
            'is_production' => true,
            'token_hash' => Environment::hashToken($token = fake()->unique()->sha1()),
            'token_hint' => substr($token, -4),
        ];
    }
}
