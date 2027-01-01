<?php

namespace Tests\Bridge\Support;

use PHPUnit\Framework\Assert;
use Symfony\Component\Process\PhpExecutableFinder;

/**
 * A PHP process of the suite that listens on a free port of this machine
 * until the test stops it. What it writes goes to a file, to read when a test
 * fails.
 */
final class LocalServer
{
    /**
     * @param  resource|null  $process
     */
    private function __construct(private $process, private readonly string $log, public readonly int $port) {}

    /**
     * @param  list<string>  $arguments  for PHP; `{port}` is replaced by the port
     * @param  array<string, string>  $environment  besides this process's own
     */
    public static function start(array $arguments, string $directory, array $environment = []): self
    {
        $port = self::freePort();
        $log = tempnam(sys_get_temp_dir(), 'bridge-server-');
        $process = proc_open(
            [(new PhpExecutableFinder)->find(), ...array_map(fn (string $argument): string => str_replace('{port}', (string) $port, $argument), $arguments)],
            [['file', '/dev/null', 'r'], ['file', $log, 'a'], ['file', $log, 'a']],
            $pipes,
            $directory,
            [...getenv(), ...$environment],
        );
        $server = new self($process, $log, $port);

        for ($attempt = 0; $attempt < 200; $attempt++) {
            $connection = @stream_socket_client("tcp://127.0.0.1:{$port}", timeout: 1);

            if ($connection !== false) {
                fclose($connection);

                return $server;
            }

            usleep(50_000);
        }

        $output = $server->output();
        $server->stop();
        Assert::fail("A server of the suite did not start: {$output}");
    }

    public function output(): string
    {
        return (string) @file_get_contents($this->log);
    }

    public function stop(): void
    {
        if ($this->process !== null) {
            proc_terminate($this->process);
            proc_close($this->process);
            $this->process = null;
            unlink($this->log);
        }
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $name = stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, strrpos($name, ':') + 1);
    }
}
