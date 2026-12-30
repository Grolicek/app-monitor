<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Core\Enums\ServiceStatus;
use App\Models\Environment;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Service> */
final class ServiceFactory extends Factory
{
    protected $model = Service::class;

    public function definition(): array
    {
        return [
            'environment_id' => Environment::factory(),
            'name' => $name = fake()->unique()->word(),
            'slug' => $name,
            'status' => ServiceStatus::Ok,
            'status_since' => now(),
            'last_seen_at' => now(),
        ];
    }
}
