<?php

/**
 * A local SMTP server for MailCheckTest. It prints its port, then serves one
 * connection according to its first argument:
 *
 * - "stalls-after-refusal" refuses the first login with 535, then does not
 *   answer the second one, as a server that slows down after a refusal does;
 * - "silent" accepts the connection and never answers.
 */
$mode = $argv[1] ?? 'stalls-after-refusal';
$server = stream_socket_server('tcp://127.0.0.1:0');

if ($server === false) {
    exit(1);
}

echo substr((string) strrchr((string) stream_socket_get_name($server, false), ':'), 1), PHP_EOL;

$connection = @stream_socket_accept($server, 10);

if ($connection === false) {
    exit(1);
}

if ($mode !== 'silent') {
    fwrite($connection, "220 stub ESMTP\r\n");
}

$logins = 0;
$expectsUsername = false;
$expectsPassword = false;

while (($line = fgets($connection)) !== false) {
    $command = strtoupper(trim($line));

    if ($mode === 'silent') {
        continue;
    }

    if ($expectsUsername) {
        $expectsUsername = false;
        $expectsPassword = true;
        fwrite($connection, "334 UGFzc3dvcmQ6\r\n");
    } elseif ($expectsPassword) {
        $expectsPassword = false;
        fwrite($connection, "535 5.7.8 Error: authentication failed\r\n");
    } elseif (strpos($command, 'EHLO') === 0) {
        fwrite($connection, "250-stub\r\n250 AUTH LOGIN PLAIN\r\n");
    } elseif (strpos($command, 'AUTH') === 0) {
        $logins++;

        // The order of the login methods depends on the version of Symfony
        // Mailer: PLAIN carries the credentials in the command, LOGIN asks
        // for them in two steps.
        if ($logins > 1) {
            continue;
        }

        if (strpos($command, 'AUTH LOGIN') === 0) {
            $expectsUsername = true;
            fwrite($connection, "334 VXNlcm5hbWU6\r\n");
        } else {
            fwrite($connection, "535 5.7.8 Error: authentication failed\r\n");
        }
    } elseif ($command === 'QUIT') {
        fwrite($connection, "221 bye\r\n");

        break;
    } else {
        fwrite($connection, "250 ok\r\n");
    }
}

fclose($connection);
