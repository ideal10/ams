<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Command runner
    |--------------------------------------------------------------------------
    |
    | Lets Admin users run artisan commands and PHP scripts in the app from
    | the browser, without a shell on the server. Off unless enabled. Every
    | run asks for the user's password and is kept in `admin_command_runs`.
    | `users` limits it to those usernames (comma-separated; empty allows
    | every Admin user). Runs go through the queue and stop after `timeout`
    | seconds; `php_binary` overrides the PHP CLI used to run them.
    |
    */

    'command_runner' => [
        'enabled' => (bool) env('ADMIN_COMMAND_RUNNER_ENABLED', false),
        'users' => array_values(array_filter(array_map('trim', explode(',', (string) env('ADMIN_COMMAND_RUNNER_USERS', ''))))),
        'timeout' => (int) env('ADMIN_COMMAND_RUNNER_TIMEOUT', 900),
        'php_binary' => env('ADMIN_COMMAND_RUNNER_PHP'),
        'max_output_bytes' => 1024 * 1024,
    ],

];
