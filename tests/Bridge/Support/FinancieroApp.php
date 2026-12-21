<?php

namespace Tests\Bridge\Support;

use PDO;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * The real Financiero of the submodule, on a throwaway database of its test
 * server and with tenancy off: its `api/*.php` served over HTTP, and its cash
 * desk. The server is the one Financiero's own database tests use, and takes
 * the same variables (`PROPERTY_TAX_TEST_DB_*`).
 */
final class FinancieroApp
{
    private const array SERVER = [
        'PROPERTY_TAX_TEST_DB_HOST' => 'financiero-test-db',
        'PROPERTY_TAX_TEST_DB_PORT' => '3306',
        'PROPERTY_TAX_TEST_DB_USER' => 'root',
        'PROPERTY_TAX_TEST_DB_PASSWORD' => 'testing',
    ];

    public readonly string $database;

    public readonly PDO $books;

    private ?LocalServer $server = null;

    /** Folder of the session files of its server. */
    private readonly string $sessions;

    /** @var array<string, string> */
    private array $settings;

    /**
     * @param  string  $create  the action of `financiero.php` that makes its database
     */
    public function __construct(string $create = 'create')
    {
        $this->settings = array_map(
            fn (string $name): string => getenv($name) ?: self::SERVER[$name],
            array_combine(array_keys(self::SERVER), array_keys(self::SERVER)),
        );
        $this->database = $this->run($create)['database'];
        Assert::assertMatchesRegularExpression('/^property_tax_test_[0-9a-f]+$/', $this->database);
        $this->sessions = sys_get_temp_dir()."/bridge-sessions-{$this->database}";
        mkdir($this->sessions);
        // A run that dies leaves nothing behind either.
        register_shutdown_function($this->stop(...));

        $this->books = new PDO(
            "mysql:host={$this->settings['PROPERTY_TAX_TEST_DB_HOST']};port={$this->settings['PROPERTY_TAX_TEST_DB_PORT']};dbname={$this->database}",
            $this->settings['PROPERTY_TAX_TEST_DB_USER'],
            $this->settings['PROPERTY_TAX_TEST_DB_PASSWORD'],
            [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_STRINGIFY_FETCHES => true],
        );
    }

    /**
     * @param  string  $token  the one AMS sends
     * @return int the port it listens on
     */
    public function serve(string $token): int
    {
        $this->settings += [
            'TENANCY_ENABLED' => 'false',
            'AMS_INBOUND_TOKEN' => $token,
            'DB_HOST' => $this->settings['PROPERTY_TAX_TEST_DB_HOST'],
            'DB_PORT' => $this->settings['PROPERTY_TAX_TEST_DB_PORT'],
            'DB_DATABASE' => $this->database,
            'DB_USERNAME' => $this->settings['PROPERTY_TAX_TEST_DB_USER'],
            'DB_PASSWORD' => $this->settings['PROPERTY_TAX_TEST_DB_PASSWORD'],
        ];
        $this->server = LocalServer::start(['-d', 'error_reporting=-1', '-d', "session.save_path={$this->sessions}", '-S', '127.0.0.1:{port}', '-t', self::path(), __DIR__.'/financiero-router.php'], self::path(), $this->settings);

        return $this->server->port;
    }

    public function port(): int
    {
        return $this->server->port;
    }

    /**
     * Where AMS answers it. Called before `serve()`.
     */
    public function connectToAms(int $port, string $token): void
    {
        $this->settings += ['AMS_SCHEME' => 'http', 'AMS_HOST' => 'localhost', 'AMS_PORT' => (string) $port, 'AMS_TOKEN' => $token];
    }

    /**
     * Variables its server starts with, over the ones it has. Called before
     * `serve()`; `{port}` is the port of that server.
     *
     * @param  array<string, string>  $settings
     */
    public function configure(array $settings): void
    {
        $this->settings = [...$this->settings, ...$settings];
    }

    /**
     * The same installation after a change of its variables: the database, the
     * address and the open sessions stay.
     *
     * @param  array<string, string>  $settings
     */
    public function restart(array $settings): void
    {
        $this->server?->restart($settings);
    }

    /**
     * The staff who sign in: see `FinancieroDesk::staff()`.
     */
    public function hire(): void
    {
        $this->run('staff', ['database' => $this->database]);
    }

    /**
     * As if the sign-ins on their way had been started long ago.
     */
    public function expireSignIns(): void
    {
        foreach (glob("{$this->sessions}/sess_*") as $file) {
            file_put_contents($file, preg_replace('/"created";i:\d+/', '"created";i:1', file_get_contents($file)));
        }
    }

    /**
     * @return array{receipt: int, notice: string}|array{refused: string}
     */
    public function collect(int $consecutive, string $date): array
    {
        return $this->run('collect', ['database' => $this->database, 'consecutive' => $consecutive, 'date' => $date]);
    }

    /**
     * @return string how AMS was told, as the cash desk shows it
     */
    public function annul(int $receipt): string
    {
        return $this->run('annul', ['database' => $this->database, 'receipt' => $receipt])['notice'];
    }

    /**
     * @return list<array<string, string|null>>
     */
    public function rows(string $sql): array
    {
        return $this->books->query($sql)->fetchAll();
    }

    public function output(): string
    {
        return (string) $this->server?->output();
    }

    public function stop(): void
    {
        $this->server?->stop();
        $this->server = null;
        $this->books->exec("DROP DATABASE IF EXISTS `{$this->database}`");
        // The access log of whoever signed in, which goes with the files of an installation without tenancy.
        array_map(unlink(...), [...glob("{$this->sessions}/sess_*"), ...glob(self::path().'/logs/logPUENTE*.TXT')]);

        if (is_dir($this->sessions)) {
            rmdir($this->sessions);
        }
    }

    public static function path(): string
    {
        return dirname(__DIR__, 3).'/financiero';
    }

    /**
     * @param  array<string, int|string>  $arguments
     * @return array<string, mixed>
     */
    private function run(string $action, array $arguments = []): array
    {
        $process = new Process([(new PhpExecutableFinder)->find(), __DIR__.'/financiero.php', $action, json_encode((object) $arguments)], self::path(), $this->settings, timeout: 60);
        $process->run();
        Assert::assertTrue($process->isSuccessful(), "Financiero could not {$action}: ".$process->getErrorOutput().$process->getOutput());

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }
}
