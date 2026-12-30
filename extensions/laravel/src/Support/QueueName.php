<?php

declare(strict_types=1);

namespace Monitor\Laravel\Support;

use Illuminate\Contracts\Config\Repository;

final readonly class QueueName
{
    public function __construct(private Repository $config) {}

    /**
     * An SQS queue is addressed by its url, of which only the name is wanted.
     */
    public function plain(string $connection, string $queue): string
    {
        $settings = (array) $this->config->get("queue.connections.{$connection}", []);

        if (($settings['driver'] ?? '') !== 'sqs') {
            return $queue;
        }

        $name = basename($queue);
        $suffix = (string) ($settings['suffix'] ?? '');

        return $suffix !== '' && str_ends_with($name, $suffix) ? substr($name, 0, -strlen($suffix)) : $name;
    }
}
