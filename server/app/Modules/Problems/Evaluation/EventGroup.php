<?php

declare(strict_types=1);

namespace App\Modules\Problems\Evaluation;

use App\Models\Event;

final readonly class EventGroup
{
    public function __construct(public string $hash, public int $count, public Event $latest) {}
}
