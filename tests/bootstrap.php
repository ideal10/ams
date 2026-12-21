<?php

use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;

require __DIR__.'/../vendor/autoload.php';

/*
 * Make sure the test database exists before any test runs.
 *
 * The local test server (`mariadb-testing` in compose.yaml) keeps its data in
 * memory, so it starts empty after every restart, and each worktree may name
 * its own database through DB_DATABASE. Parallel runs connect to that base
 * database to create one copy per worker, so it has to exist up front; the
 * tests migrate their own databases. The server may still be starting when the
 * suite does, so connection failures are retried for a while.
 */
(function (): void {
    $app = require __DIR__.'/../bootstrap/app.php';
    $app->bootstrapWith([LoadEnvironmentVariables::class, LoadConfiguration::class]);

    $config = $app['config']->get('database.connections.'.$app['config']->get('database.default'));

    if (! in_array($config['driver'] ?? null, ['mysql', 'mariadb'], true)) {
        return;
    }

    $dsn = sprintf('mysql:host=%s;port=%s', $config['host'], $config['port']);
    $deadline = time() + 60;

    while (true) {
        try {
            $pdo = new PDO($dsn, $config['username'], $config['password']);

            break;
        } catch (PDOException $e) {
            if (time() >= $deadline) {
                throw new RuntimeException(
                    "Cannot reach the test database server at {$config['host']}:{$config['port']}. Is it running? Start it with `vendor/bin/sail up -d`.",
                    previous: $e,
                );
            }

            sleep(1);
        }
    }

    $pdo->exec('create database if not exists `'.str_replace('`', '``', $config['database']).'`');
})();
