<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Recording;

use App\Core\Enums\ServiceStatus;
use App\Modules\Ingest\Reading\Fields;
use Illuminate\Validation\ValidationException;

/**
 * What one heartbeat or health report says about a service.
 */
final readonly class ServiceReport
{
    /**
     * @param  ServiceStatus|null  $status  Null when the service only says that it is alive.
     * @param  list<array{name: string, status: string, value: string|null, output: string|null}>|null  $health
     */
    public function __construct(
        public string $service,
        public ?string $kind,
        public ?ServiceStatus $status,
        public ?array $health,
        public ?string $release,
        public ?int $expectedEverySeconds,
        public bool $didAnswer,
    ) {}

    public static function serviceName(Fields $fields): string
    {
        return $fields->text('service', 100) ?? throw ValidationException::withMessages(['service' => 'The service field is required.']);
    }

    public static function kind(Fields $fields): ?string
    {
        $kind = $fields->text('kind', 30);

        return $kind !== null && preg_match('/^[a-z0-9_-]+$/i', $kind) === 1 ? strtolower($kind) : null;
    }
}
