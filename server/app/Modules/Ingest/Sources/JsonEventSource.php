<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Sources;

use App\Core\Contracts\Source;
use App\Core\Data\IncomingEvent;
use App\Models\Environment;
use App\Modules\Ingest\Reading\Fields;

final readonly class JsonEventSource implements Source
{
    public function __construct(private JsonEventReader $reader) {}

    public static function key(): string
    {
        return 'json';
    }

    /**
     * @param  array<string, mixed>  $delivery
     * @return iterable<IncomingEvent>
     */
    public function read(Environment $environment, array $delivery): iterable
    {
        foreach (Fields::from($delivery)->list('events') as $event) {
            $event = is_array($event) ? $this->reader->read(new Fields($event)) : null;

            if ($event !== null) {
                yield $event;
            }
        }
    }
}
