<?php

declare(strict_types=1);

/*
 * Faux site en https. Arguments : fichier du certificat et de sa clé, port.
 */

$context = stream_context_create(['ssl' => ['local_cert' => $argv[1], 'allow_self_signed' => true, 'verify_peer' => false]]);
$server = stream_socket_server('ssl://127.0.0.1:'.$argv[2], $code, $message, \STREAM_SERVER_BIND | \STREAM_SERVER_LISTEN, $context);
if (false === $server) {
    exit($message);
}
for ($i = 0; $i < 20; ++$i) {
    if ($client = @stream_socket_accept($server, 30)) {
        fread($client, 8192);
        fwrite($client, "HTTP/1.1 200 OK\r\nContent-Length: 2\r\nConnection: close\r\n\r\nok");
        fclose($client);
    }
}
