<?php

// A stand-in for ClamAV that speaks its protocol. It calls a file bad when it holds the word BADFILE.
$server = stream_socket_server('tcp://127.0.0.1:0');
echo stream_socket_get_name($server, false), "\n";
while ($c = @stream_socket_accept($server, 60)) {
    $command = '';
    while (! str_ends_with($command, "\0")) {
        $command .= fread($c, 1);
    }
    if ($command === "zPING\0") {
        fwrite($c, "PONG\0");
    } else {
        $all = '';
        while (($n = unpack('N', (string) stream_get_contents($c, 4))[1] ?? 0) > 0) {
            $all .= stream_get_contents($c, $n);
        }
        fwrite($c, str_contains($all, 'BADFILE') ? "stream: Test-File FOUND\0" : "stream: OK\0");
    }
    fclose($c);
}
