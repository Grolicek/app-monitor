<?php

declare(strict_types=1);

namespace App\Modules\Setup\Hints;

/**
 * The commands a person copies into the terminal of the host. Which one works depends on how the server was started.
 */
final readonly class HostCommands
{
    private const string PRINT_LINK = 'php artisan monitor:setup-link';

    public function __construct(private HostHints $hints) {}

    public function setupLink(): string
    {
        return match (true) {
            $this->hints->engine() !== null => 'monitor-setup link',
            is_file('/run/.containerenv') => 'podman exec monitor-web '.self::PRINT_LINK,
            is_file('/.dockerenv') => 'docker compose exec web '.self::PRINT_LINK,
            default => self::PRINT_LINK,
        };
    }

    /**
     * The installer takes over a server that somebody started without it, and adds the updater.
     */
    public function installUpdater(): string
    {
        $repository = $this->hints->repository();

        return match (true) {
            $this->hints->engine() !== null => 'monitor-setup change --updater on',
            $repository !== null => "curl -fsSL https://github.com/{$repository}/releases/latest/download/install.sh | bash",
            default => 'bash install.sh',
        };
    }
}
