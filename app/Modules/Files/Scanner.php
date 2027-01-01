<?php

namespace App\Modules\Files;

use RuntimeException;

/** Asks ClamAV, which runs beside the platform, whether a file is safe. Files never leave our own servers. */
final class Scanner
{
    public function on(): bool
    {
        return trim((string) config('services.clamav.host')) !== '';
    }

    public function answers(): bool
    {
        try {
            return $this->on() && str_contains($this->talk("zPING\0"), 'PONG');
        } catch (RuntimeException) {
            return false;
        }
    }

    /** @throws RuntimeException when the scanner does not give a clear answer */
    public function safe(string $path): bool
    {
        $f = fopen($path, 'rb');
        if ($f === false) {
            throw new RuntimeException('The file cannot be read.');
        }
        try {
            $reply = $this->talk("zINSTREAM\0", function ($socket) use ($f): void {
                while (! feof($f)) {
                    $part = (string) fread($f, 65536);
                    if ($part !== '') {
                        $this->put($socket, pack('N', strlen($part)).$part);
                    }
                }
                $this->put($socket, pack('N', 0));
            });
        } finally {
            fclose($f);
        }

        return match (true) {
            str_ends_with($reply, ' FOUND') => false,
            $reply === 'stream: OK' => true,
            default => throw new RuntimeException('The scanner gave no clear answer.'),
        };
    }

    /** @param (callable(resource): void)|null $send */
    private function talk(string $command, ?callable $send = null): string
    {
        $s = @stream_socket_client('tcp://'.config('services.clamav.host').':'.(int) config('services.clamav.port'), $no, $why, 3);
        if ($s === false) {
            throw new RuntimeException('The scanner does not answer.');
        }
        stream_set_timeout($s, 30);
        $this->put($s, $command);
        if ($send) {
            $send($s);
        }
        $reply = (string) stream_get_contents($s, 4096);
        fclose($s);

        return trim($reply, "\0\r\n ");
    }

    /** @param resource $s */
    private function put($s, string $bytes): void
    {
        for ($at = 0; $at < strlen($bytes); $at += $n) {
            $n = @fwrite($s, substr($bytes, $at));
            if (! $n) {
                throw new RuntimeException('The scanner stopped listening.');
            }
        }
    }
}
