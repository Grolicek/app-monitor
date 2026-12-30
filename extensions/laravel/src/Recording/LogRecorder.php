<?php

declare(strict_types=1);

namespace Monitor\Laravel\Recording;

use Illuminate\Log\Events\MessageLogged;
use Throwable;

final readonly class LogRecorder
{
    private const array LEVELS = [
        'debug' => 0,
        'info' => 1,
        'notice' => 2,
        'warning' => 3,
        'error' => 4,
        'critical' => 5,
        'alert' => 6,
        'emergency' => 7,
    ];

    private const int LONGEST_MESSAGE = 2_000;

    private int $lowestLevel;

    public function __construct(private Recorder $recorder, string $lowestLevel)
    {
        $this->lowestLevel = self::LEVELS[$lowestLevel] ?? self::LEVELS['warning'];
    }

    public function __invoke(MessageLogged $event): void
    {
        try {
            $level = strtolower((string) $event->level);
            $isReportedException = ($event->context['exception'] ?? null) instanceof Throwable;

            if (self::LEVELS[$level] < $this->lowestLevel || $isReportedException) {
                return;
            }

            $execution = $this->recorder->execution();

            $this->recorder->recordExecution('log', microtime(true), "log,{$level}", [
                'execution_source' => $execution->source,
                'execution_id' => $execution->traceId(),
                'execution_preview' => $execution->preview,
                'level' => $level,
                'message' => mb_strcut((string) $event->message, 0, self::LONGEST_MESSAGE),
            ]);
        } catch (Throwable) {
            return;
        }
    }
}
