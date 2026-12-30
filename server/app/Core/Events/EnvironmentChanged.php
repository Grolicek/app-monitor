<?php

declare(strict_types=1);

namespace App\Core\Events;

use App\Core\Enums\ChangedPart;

/**
 * Tells that stored data of an environment changed in a way that no model event shows.
 */
final readonly class EnvironmentChanged
{
    public function __construct(public int $environmentId, public ChangedPart $part) {}
}
