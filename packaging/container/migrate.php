<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const MIGRATION_LOCK = 7_264_019_553;
const CONNECTION_ATTEMPTS = 60;
const SUCCESS = 0;
const DATABASE_UNREACHABLE = 69;

require '/app/server/vendor/autoload.php';

$application = require '/app/server/bootstrap/app.php';
$console = $application->make(Kernel::class);
$console->bootstrap();

$hasLock = false;
$failures = 0;
$reason = '';

// waiting blocks index builds
while (! $hasLock && $failures < CONNECTION_ATTEMPTS) {
    try {
        $hasLock = (bool) DB::scalar('select pg_try_advisory_lock(?)', [MIGRATION_LOCK]);
        $failures = 0;

        if (! $hasLock) {
            sleep(1);
        }
    } catch (QueryException $exception) {
        $reason = $exception->getPrevious()?->getMessage() ?? 'unknown reason';
        $failures++;
        DB::purge();
        sleep(1);
    }
}

if (! $hasLock) {
    fwrite(STDERR, "The database cannot be reached: {$reason}\n");
    exit(DATABASE_UNREACHABLE);
}

$status = $console->call('migrate', ['--force' => true]);

if ($status !== SUCCESS) {
    fwrite(STDERR, $console->output());
}

DB::select('select pg_advisory_unlock(?)', [MIGRATION_LOCK]);

exit($status);
