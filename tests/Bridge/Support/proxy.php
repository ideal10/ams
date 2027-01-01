<?php

/**
 * Passes what one application sends to the other, and cuts the connection when
 * the test asks: before the request arrives, or once it was answered, so that
 * whoever sent it never learns. It is a process of its own, without either
 * application (see `Cable`).
 *
 * Usage: php proxy.php <port to listen on> <port to pass to> <file with the cuts>
 */
[, $listen, $target, $plan] = $argv + [1 => '', 2 => '', 3 => ''];

/** Takes the next cut that is for this request, if any: `before`, `after` or ''. */
function takeCut(string $plan, string $path): string
{
    $cuts = json_decode((string) @file_get_contents($plan), true) ?: [];

    foreach ($cuts as $index => $cut) {
        if (str_contains($path, $cut['path'])) {
            unset($cuts[$index]);
            file_put_contents($plan, json_encode(array_values($cuts)));

            return $cut['moment'];
        }
    }

    return '';
}

$server = stream_socket_server("tcp://127.0.0.1:{$listen}", $code, $message);

if ($server === false) {
    fwrite(STDERR, $message);
    exit(1);
}

while (true) {
    $client = @stream_socket_accept($server, 3600);

    if ($client === false) {
        continue;
    }

    stream_set_timeout($client, 35);
    $head = '';

    while (! str_contains($head, "\r\n\r\n") && ($read = fread($client, 8192)) !== '' && $read !== false) {
        $head .= $read;
    }

    // Whoever only looks whether it is listening sends nothing.
    if (! str_contains($head, "\r\n\r\n")) {
        fclose($client);

        continue;
    }

    [$head, $body] = explode("\r\n\r\n", $head, 2);
    $length = preg_match('/^content-length:\s*(\d+)/im', $head, $match) === 1 ? (int) $match[1] : 0;

    while (strlen($body) < $length && ($read = fread($client, $length - strlen($body))) !== '' && $read !== false) {
        $body .= $read;
    }

    $cut = takeCut($plan, explode(' ', $head)[1] ?? '');
    $answer = '';

    if ($cut !== 'before' && ($upstream = @stream_socket_client("tcp://127.0.0.1:{$target}", timeout: 5)) !== false) {
        stream_set_timeout($upstream, 35);
        $head = preg_replace('/^(connection|expect):.*\r\n/im', '', $head."\r\n");
        fwrite($upstream, $head."Connection: close\r\n\r\n".$body);
        $answer = (string) stream_get_contents($upstream);
        fclose($upstream);
    }

    if ($cut === '' && $answer !== '') {
        fwrite($client, $answer);
    }

    fclose($client);
}
