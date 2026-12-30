<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Recording;

use App\Modules\Ingest\Reading\Fields;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final readonly class Deployment
{
    public function __construct(
        public string $version,
        public CarbonImmutable $deployedAt,
        public ?string $reference = null,
        public ?string $name = null,
        public ?string $url = null,
    ) {}

    public static function from(Fields $fields): self
    {
        $version = $fields->text('deploy') ?? throw ValidationException::withMessages(['deploy' => 'The deploy field is required.']);
        $url = $fields->text('url', 2000);
        $isWebAddress = $url !== null && preg_match('#^https?://[^\s]+$#i', $url) === 1;

        return new self(
            version: $version,
            deployedAt: $fields->pastMoment('timestamp') ?? CarbonImmutable::now('UTC'),
            reference: $fields->text('ref'),
            name: $fields->text('name'),
            url: $isWebAddress ? $url : null,
        );
    }
}
