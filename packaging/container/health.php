<?php

declare(strict_types=1);

const HEALTHY = 0;
const UNHEALTHY = 1;

$context = stream_context_create(['http' => ['timeout' => 4, 'ignore_errors' => false]]);
$answer = @file_get_contents('http://127.0.0.1:8081/readyz', context: $context);

exit($answer === false ? UNHEALTHY : HEALTHY);
