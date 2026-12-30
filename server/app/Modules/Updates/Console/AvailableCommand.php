<?php

declare(strict_types=1);

namespace App\Modules\Updates\Console;

use App\Modules\Updates\StandardInput;
use App\Modules\Updates\UpdaterReports;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

final class AvailableCommand extends Command
{
    protected $signature = 'monitor:update:available';

    protected $description = 'Take the version that the updater found, as JSON on the standard input';

    public function handle(UpdaterReports $reports, StandardInput $input): int
    {
        try {
            $reports->available($input->json());
        } catch (ValidationException $exception) {
            $this->output->getErrorStyle()->writeln($exception->validator->errors()->all());

            return self::INVALID;
        }

        return self::SUCCESS;
    }
}
