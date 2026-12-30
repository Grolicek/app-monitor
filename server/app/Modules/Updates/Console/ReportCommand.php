<?php

declare(strict_types=1);

namespace App\Modules\Updates\Console;

use App\Modules\Updates\StandardInput;
use App\Modules\Updates\UpdaterReports;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

final class ReportCommand extends Command
{
    private const string RUN_ID = '/^[1-9]\d{0,17}$/D';

    protected $signature = 'monitor:update:report {run : Number of the run}';

    protected $description = 'Take the progress of one update, as JSON on the standard input';

    public function handle(UpdaterReports $reports, StandardInput $input): int
    {
        $run = (string) $this->argument('run');

        try {
            $isKnown = preg_match(self::RUN_ID, $run) === 1 && $reports->progress((int) $run, $input->json());
        } catch (ValidationException $exception) {
            $this->output->getErrorStyle()->writeln($exception->validator->errors()->all());

            return self::INVALID;
        }

        if (! $isKnown) {
            $this->output->getErrorStyle()->writeln('There is no such run.');

            return self::INVALID;
        }

        return self::SUCCESS;
    }
}
