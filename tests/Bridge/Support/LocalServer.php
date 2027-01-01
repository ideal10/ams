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
    /** @var resource|null */
    private $process = null;

    private string $log = '';

    /**
     * @param  list<string>  $arguments
     * @param  array<string, string>  $environment
     */
    private function __construct(private readonly array $arguments, private readonly string $directory, private array $environment, public readonly int $port) {}

    /**
     * @param  list<string>  $arguments  for PHP; `{port}` is replaced by the port
     * @param  array<string, string>  $environment  besides this process's own; `{port}` too
     */
    public static function start(array $arguments, string $directory, array $environment = []): self
    {
        $server = new self($arguments, $directory, $environment, self::freePort());
        $server->run();

        return $server;
    }

    /**
     * Stops it if it runs, and starts it on the same port with these
     * variables over the ones it had.
     *
     * @param  array<string, string>  $environment
     */
    public function restart(array $environment = []): void
    {
        $this->stop();
        $this->environment = [...$this->environment, ...$environment];
        $this->run();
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

    private function run(): void
    {
        $this->log = tempnam(sys_get_temp_dir(), 'bridge-server-');
        $withPort = fn (string $value): string => str_replace('{port}', (string) $this->port, $value);
        $this->process = proc_open(
            [(new PhpExecutableFinder)->find(), ...array_map($withPort, $this->arguments)],
            [['file', '/dev/null', 'r'], ['file', $this->log, 'a'], ['file', $this->log, 'a']],
            $pipes,
            $this->directory,
            [...getenv(), ...array_map($withPort, $this->environment)],
        );

        for ($attempt = 0; $attempt < 200; $attempt++) {
            $connection = @stream_socket_client("tcp://127.0.0.1:{$this->port}", timeout: 1);

            if ($connection !== false) {
                fclose($connection);

                return;
            }

            usleep(50_000);
        }

        $output = $this->output();
        $this->stop();
        Assert::fail("A server of the suite did not start: {$output}");
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $name = stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, strrpos($name, ':') + 1);
    }
}
