<?php

declare(strict_types=1);

namespace App\Modules\Setup\Steps;

/**
 * One step of the guided setup. It asks the settings whether it is done, so a change elsewhere counts as well.
 */
interface SetupStep
{
    public static function key(): string;

    public static function isRequired(): bool;

    public function isDone(): bool;

    /**
     * Proves that the step works. It may ask other servers and takes a few seconds at most.
     */
    public function check(): StepCheck;
}
