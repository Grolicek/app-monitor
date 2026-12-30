<?php

declare(strict_types=1);

namespace Tests\Feature\Live;

use App\Modules\Live\ChangeCollector;
use App\Modules\Live\Hub;
use App\Modules\Live\Listeners;
use App\Modules\Live\PublishWindow;
use Illuminate\Support\Facades\File;

final class RecordingHub implements Hub
{
    /** @var list<array{topics: list<string>, message: array<string, mixed>}> */
    public array $signals = [];

    public bool $accepts = true;

    public function __construct(private readonly string $folder) {}

    public static function install(bool $speaksAtOnce = true): self
    {
        $folder = storage_path('framework/testing/live-'.bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($folder);
        $hub = new self($folder);
        app()->instance(Hub::class, $hub);
        app()->instance(ChangeCollector::class, new ChangeCollector($hub, new PublishWindow($folder), new Listeners, $speaksAtOnce));

        return $hub;
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function isReady(): bool
    {
        return true;
    }

    public function publish(array $topics, string $message): bool
    {
        if ($this->accepts) {
            $this->signals[] = ['topics' => $topics, 'message' => json_decode($message, true)];
        }

        return $this->accepts;
    }

    public function openWindow(): void
    {
        File::cleanDirectory($this->folder);
        $this->signals = [];
    }

    /**
     * @return list<string>
     */
    public function parts(): array
    {
        $parts = array_values(array_unique(array_merge([], ...array_map(static fn (array $signal): array => $signal['message']['parts'], $this->signals))));
        sort($parts);

        return $parts;
    }

    public function remove(): void
    {
        File::deleteDirectory($this->folder);
    }
}
