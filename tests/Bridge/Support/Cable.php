<?php

namespace Tests\Bridge\Support;

/**
 * One direction of the connection between both applications, which a test can
 * cut for one call.
 */
final class Cable
{
    private function __construct(private LocalServer $proxy, private string $plan) {}

    public static function to(int $port): self
    {
        $plan = tempnam(sys_get_temp_dir(), 'bridge-cable-');

        return new self(LocalServer::start([__DIR__.'/proxy.php', '{port}', (string) $port, $plan], __DIR__), $plan);
    }

    public function port(): int
    {
        return $this->proxy->port;
    }

    /**
     * The next call whose path has this never arrives.
     */
    public function loseNextCallTo(string $path): void
    {
        $this->cut('before', $path);
    }

    /**
     * The next call whose path has this is taken, and its answer never comes back.
     */
    public function loseNextAnswerFrom(string $path): void
    {
        $this->cut('after', $path);
    }

    /**
     * Whether every cut asked for was made.
     */
    public function isIntact(): bool
    {
        return (json_decode((string) file_get_contents($this->plan), true) ?: []) === [];
    }

    public function remove(): void
    {
        $this->proxy->stop();
        unlink($this->plan);
    }

    private function cut(string $moment, string $path): void
    {
        $cuts = json_decode((string) file_get_contents($this->plan), true) ?: [];
        file_put_contents($this->plan, json_encode([...$cuts, ['moment' => $moment, 'path' => $path]]));
    }
}
