<?php

declare(strict_types=1);

$info = $argv[1];
$server = stream_socket_server('tcp://127.0.0.1:0');
echo substr(strrchr(stream_socket_get_name($server, false), ':'), 1), PHP_EOL;

$connection = stream_socket_accept($server, 20);
$header = stream_get_contents($connection, 13);
$body = stream_get_contents($connection, unpack('V', $header, 5)[1]);
$answer = json_encode(['response' => 'success', 'info' => $info]);
fwrite($connection, "ZBXD\x01".pack('VV', strlen($answer), 0).$answer);
fclose($connection);

echo base64_encode($header.$body);
