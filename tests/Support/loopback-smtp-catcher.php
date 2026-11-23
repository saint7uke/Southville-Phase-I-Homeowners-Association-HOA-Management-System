<?php

declare(strict_types=1);

// Synthetic SMTP integration fixture. It cannot bind an external interface.
$directory = realpath($argv[1] ?? '');
if (PHP_SAPI !== 'cli' || ! $directory || dirname($directory) !== realpath(sys_get_temp_dir())
    || ! str_starts_with(basename($directory), 'hoa-smtp-test-')) {
    exit(2);
}
$server = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN);
if (! is_resource($server)) {
    exit(3);
}
file_put_contents($directory.'/port', substr(strrchr(stream_socket_get_name($server, false), ':'), 1));
$client = stream_socket_accept($server, 20);
if (! is_resource($client)) {
    exit(4);
}
stream_set_timeout($client, 15);
fwrite($client, "220 loopback.audit.test ESMTP\r\n");
$commands = [];
$bytes = 0;
$data = false;
$accepted = false;
while (($line = fgets($client)) !== false) {
    if ($data) {
        if ($line === ".\r\n") {
            $data = false;
            $accepted = true;
            fwrite($client, "250 accepted-by-synthetic-catcher\r\n");
        } else {
            $bytes += strlen($line);
        }

        continue;
    }
    $verb = strtoupper(strtok(trim($line), ' '));
    $commands[] = $verb;
    if ($verb === 'QUIT') {
        fwrite($client, "221 bye\r\n");
        break;
    }
    if (in_array($verb, ['EHLO', 'HELO'], true)) {
        fwrite($client, "250 loopback.audit.test\r\n");
    } elseif ($verb === 'RCPT') {
        // Any real recipient is rejected even if a test accidentally supplies one.
        fwrite($client, str_ends_with(strtolower(trim($line)), '@audit.example.test>') ? "250 synthetic recipient\r\n" : "550 test recipients only\r\n");
    } elseif ($verb === 'DATA') {
        $data = true;
        fwrite($client, "354 end with dot\r\n");
    } elseif (in_array($verb, ['MAIL', 'RSET', 'NOOP'], true)) {
        fwrite($client, "250 ok\r\n");
    } else {
        fwrite($client, "502 not implemented\r\n");
    }
}
fclose($client);
fclose($server);
echo json_encode(['accepted_by_catcher' => $accepted, 'message_bytes' => $bytes, 'commands' => $commands, 'real_delivery' => false], JSON_THROW_ON_ERROR);
