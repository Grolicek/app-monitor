<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const MIGRATION_LOCK = 7_264_019_553;
const CONNECTION_ATTEMPTS = 60;
const LOCK_WAIT = '10s';
const LOCK_ATTEMPTS = 6;
const LOCK_PAUSE_SECONDS = 5;
const LOCK_NOT_AVAILABLE = '55P03';
const SUCCESS = 0;
const FAILURE = 1;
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

DB::statement("set lock_timeout = '".LOCK_WAIT."'");
$status = null;

for ($attempt = 1; $status === null; $attempt++) {
    try {
        $status = $console->call('migrate', ['--force' => true]);

        if ($status !== SUCCESS) {
            fwrite(STDERR, $console->output());
        }
    } catch (Throwable $exception) {
        $isBusy = $exception instanceof QueryException && $exception->getCode() === LOCK_NOT_AVAILABLE;

        if ($isBusy && $attempt < LOCK_ATTEMPTS) {
            sleep(LOCK_PAUSE_SECONDS);

            continue;
        }

        fwrite(STDERR, "A migration failed: {$exception->getMessage()}\n");
        $status = FAILURE;
    }
}

DB::select('select pg_advisory_unlock(?)', [MIGRATION_LOCK]);

exit($status);
