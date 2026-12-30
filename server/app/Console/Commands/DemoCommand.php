<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Demo\DemoWorkspace;
use App\Http\Api\Queries\WorkspaceOverview;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use RuntimeException;

final class DemoCommand extends Command
{
    protected $signature = 'monitor:demo
        {--password= : Password of the demo owner, random when absent}
        {--people : Only add missing people to the existing demo}
        {--force : Run in production}';

    protected $description = 'Create or replace the demo workspace';

    public function handle(DemoWorkspace $demo, WorkspaceOverview $overview): int
    {
        if ($this->laravel->isProduction() && ! $this->option('force')) {
            $this->components->error('This is a production installation. Add --force to create the demo workspace anyway.');

            return self::FAILURE;
        }

        if ($this->option('people')) {
            return $this->addPeople($demo);
        }

        $startedAt = microtime(true);
        $password = (string) ($this->option('password') ?: Str::random(16));

        try {
            $workspace = $demo->replace($password);
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $overview->forget($workspace);
        $this->components->info(sprintf('The demo workspace is ready after %d seconds.', (int) round(microtime(true) - $startedAt)));
        $this->components->twoColumnDetail('Address', url("/{$workspace->slug}"));
        $this->components->twoColumnDetail('Email', DemoWorkspace::OWNER_EMAIL);
        $this->components->twoColumnDetail('Password', $password);

        return self::SUCCESS;
    }

    private function addPeople(DemoWorkspace $demo): int
    {
        try {
            $demo->addPeople();
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info('The demo workspace has all its people.');

        return self::SUCCESS;
    }
}
