<?php

declare(strict_types=1);

use App\Modules\Live\LiveKeys;

require '/app/server/app/Modules/Live/LiveKeys.php';

$keys = LiveKeys::from(getenv('MONITOR_LIVE_KEY') ?: null, (string) getenv('APP_KEY'));

echo $keys->publisher, ' ', $keys->subscriber, PHP_EOL;
