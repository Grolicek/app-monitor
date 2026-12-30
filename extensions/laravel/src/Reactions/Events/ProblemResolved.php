<?php

declare(strict_types=1);

namespace Monitor\Laravel\Reactions\Events;

use Monitor\Laravel\Reactions\Place;
use Monitor\Laravel\Reactions\Problem;

final readonly class ProblemResolved implements ProblemEvent
{
    public function __construct(public Problem $problem, public Place $place) {}
}
