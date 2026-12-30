<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Recording;

use App\Models\Environment;
use App\Modules\Ingest\Reading\Fields;
use Illuminate\Validation\ValidationException;

/**
 * Applies the heartbeats, queue sizes and schedule lists that travel beside the official records.
 */
final readonly class MonitorRecords
{
    private const int MAXIMUM_PER_DELIVERY = 1000;

    public function __construct(
        private HeartbeatReader $heartbeats,
        private ServiceRecorder $services,
        private QueueRecorder $queues,
        private ScheduleRecorder $schedule,
    ) {}

    /**
     * @param  array<string, mixed>  $delivery
     */
    public function apply(Environment $environment, array $delivery): int
    {
        $applied = 0;

        foreach (Fields::from($delivery)->list('records') as $record) {
            $type = is_array($record) ? $record['t'] ?? null : null;

            if (! is_string($type) || ! str_starts_with($type, 'monitor-') || $applied >= self::MAXIMUM_PER_DELIVERY) {
                continue;
            }

            try {
                $applied += $this->applyOne($environment, $type, new Fields($record)) ? 1 : 0;
            } catch (ValidationException) {
                continue;
            }
        }

        return $applied;
    }

    private function applyOne(Environment $environment, string $type, Fields $record): bool
    {
        switch ($type) {
            case 'monitor-heartbeat':
                $this->services->record($environment, $this->heartbeats->read($record));

                return true;
            case 'monitor-queues':
                $this->queues->record($environment, $record);

                return true;
            case 'monitor-schedule':
                $this->schedule->record($environment, $record);

                return true;
            default:
                return false;
        }
    }
}
