<?php

namespace App\Enums;

/**
 * What an Admin command run executes.
 */
enum AdminCommandKind: string
{
    /** An artisan command with its arguments. */
    case Artisan = 'artisan';

    /** A PHP script run in a booted copy of the app. */
    case Php = 'php';

    /** Several artisan commands, one per line, run in order until one fails. */
    case Script = 'script';
}
