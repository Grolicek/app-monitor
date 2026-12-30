<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Core\Data\IncomingEvent;
use App\Models\Environment;

interface Source
{
    public static function key(): string;

    /**
     * Translate one decoded delivery into common events with private data removed.
     *
     * @param  array<string, mixed>  $delivery
     * @return iterable<IncomingEvent>
     */
    public function read(Environment $environment, array $delivery): iterable;
}
