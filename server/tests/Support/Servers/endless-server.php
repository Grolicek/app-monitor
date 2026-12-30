<?php

declare(strict_types=1);

$server = stream_socket_server('tcp://127.0.0.1:0');
echo substr(strrchr(stream_socket_get_name($server, false), ':'), 1), PHP_EOL;

$connection = stream_socket_accept($server, 20);
fread($connection, 8192);
fwrite($connection, "HTTP/1.1 200 OK\r\nConnection: close\r\n\r\n");

for ($part = 0; $part < 300; $part++) {
    fwrite($connection, str_repeat('x', 10_000));
}

fclose($connection);
