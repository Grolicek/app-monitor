<?php

declare(strict_types=1);

$server = stream_socket_server('ssl://127.0.0.1:0', $code, $message, context: stream_context_create([
    'ssl' => ['local_cert' => $argv[1]],
]));
echo substr(strrchr(stream_socket_get_name($server, false), ':'), 1), PHP_EOL;

@stream_socket_accept($server, 20);
