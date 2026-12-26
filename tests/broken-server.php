<?php

// A server that fails on purpose, for test.php. It prints its port, and
// answers GET /log with the requests so far. With a PEM file as argument it
// speaks TLS.

declare(strict_types=1);

$pem = $argv[1] ?? null;
$server = stream_socket_server(
    ($pem === null ? 'tcp' : 'tls') . '://127.0.0.1:0',
    context: stream_context_create(['ssl' => ['local_cert' => $pem ?? '']]),
);
echo parse_url('tcp://' . stream_socket_get_name($server, false), PHP_URL_PORT), "\n";
$log = [];
$count = [];
while (true) {
    $c = @stream_socket_accept($server, 60);
    if ($c === false) {
        continue; // the other side did not like the certificate
    }
    [$method, $target] = explode(' ', (string) fgets($c)) + ['', ''];
    $length = 0;
    while (($line = trim((string) fgets($c))) !== '') {
        if (stripos($line, 'content-length:') === 0) {
            $length = (int) substr($line, 15);
        }
    }
    $body = $length > 0 ? (string) stream_get_contents($c, $length) : '';
    $path = explode('?', $target)[0];
    if ($path === '/log') {
        $answer = json_encode($log);
        fwrite($c, "HTTP/1.1 200 OK\r\nContent-Length: " . strlen($answer) . "\r\nConnection: close\r\n\r\n$answer");
        fclose($c);
        continue;
    }
    $log[] = "$method $target " . strlen($body);
    $n = $count[$path] = ($count[$path] ?? 0) + 1;
    $error = '<!DOCTYPE x [<!ENTITY f SYSTEM "file:///etc/passwd">]><Error><Code>Slow</Code><Message>a &lt;b&gt; &f;</Message></Error>';
    [$status, $said, $sent] = match (basename($path)) {
        'busy-twice' => $n < 3 ? ['503 Busy', strlen($error), $error] : ['200 OK', 2, 'ok'],
        'busy' => ['503 Busy', strlen($error), $error],
        'cut-once' => ['200 OK', 6, $n < 2 ? 'who' : 'whole!'],
        'cut' => ['200 OK', 6, 'who'],
        'moved' => ['307 Temporary Redirect', 0, ''],
        'page' => ['200 OK', 6, '<html>'],
        default => ['200 OK', 2, '{}'],
    };
    fwrite($c, "HTTP/1.1 $status\r\nLocation: /b1b/elsewhere\r\nContent-Length: $said\r\nConnection: close\r\n\r\n$sent");
    fclose($c);
}
