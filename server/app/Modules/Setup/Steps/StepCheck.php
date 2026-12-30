<?php

declare(strict_types=1);

namespace App\Modules\Setup\Steps;

use App\Core\Data\TestOutcome;
use App\Core\Enums\ServiceStatus;

/** The message is shown to people and therefore never holds a secret. */
final readonly class StepCheck
{
    public function __construct(public ServiceStatus $status, public string $message) {}

    public static function of(TestOutcome $outcome): self
    {
        return new self($outcome->isOk ? ServiceStatus::Ok : ServiceStatus::Critical, $outcome->message);
    }
}
