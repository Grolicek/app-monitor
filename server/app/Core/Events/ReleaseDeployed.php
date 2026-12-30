<?php

declare(strict_types=1);

namespace App\Core\Events;

use App\Models\Release;

final readonly class ReleaseDeployed
{
    public function __construct(public Release $release) {}
}
