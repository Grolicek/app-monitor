<?php

declare(strict_types=1);

namespace Monitor\Laravel\Health\Checks;

use Monitor\Laravel\Beat\KnownQueues;
use Monitor\Laravel\Beat\QueueMeter;
use Monitor\Laravel\Health\HealthCheck;
use Monitor\Laravel\Health\HealthResult;

final readonly class QueueCheck implements HealthCheck
{
    private const int WARNING_SECONDS = 300;

    private const int CRITICAL_SECONDS = 900;

    public function __construct(private KnownQueues $known, private QueueMeter $meter) {}

    public function name(): string
    {
        return 'queue:oldestDueJob';
    }

    public function run(): HealthResult
    {
        $oldest = 0;
        $slowest = '';

        foreach ($this->known->all() as $target) {
            $queue = $this->meter->measure($target);

            if ($queue === null) {
                return HealthResult::fail("The queue {$target->name} does not answer.");
            }

            if ($queue['oldestDueSeconds'] > $oldest) {
                $oldest = $queue['oldestDueSeconds'];
                $slowest = $target->name;
            }
        }

        $output = "A job waits too long in the queue {$slowest}.";

        return match (true) {
            $oldest >= self::CRITICAL_SECONDS => HealthResult::fail($output, $oldest, 's'),
            $oldest >= self::WARNING_SECONDS => HealthResult::warn($output, $oldest, 's'),
            default => HealthResult::pass($oldest, 's'),
        };
    }
}
