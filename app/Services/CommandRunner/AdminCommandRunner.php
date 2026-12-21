<?php

namespace App\Services\CommandRunner;

use App\Enums\AdminCommandKind;
use App\Enums\AdminCommandRunStatus;
use App\Models\AdminCommandRun;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use InvalidArgumentException;
use Symfony\Component\Console\Command\Command;
use Throwable;

use function Illuminate\Support\php_binary;

/**
 * Runs what Admin users submit to the command runner in a separate PHP
 * process, never inside the web or queue worker process: an artisan command
 * as `php artisan <command> <arguments> --no-interaction`, or a PHP script
 * fed on standard input to a `php` process that boots the app first. No
 * shell is involved, so arguments cannot chain other programs.
 */
class AdminCommandRunner
{
    /**
     * Commands that wait for input or never return; they would only hold a
     * queue worker until the timeout.
     *
     * @var list<string>
     */
    public const UNAVAILABLE_COMMANDS = [
        'tinker',
        'serve',
        'queue:work',
        'queue:listen',
        'schedule:work',
        'pail',
        'boost:mcp',
        'mcp:start',
        'mcp:inspector',
    ];

    /**
     * Seconds between output saves while a command runs.
     */
    private const SAVE_INTERVAL = 1.0;

    /**
     * The artisan commands that can be run, by name.
     *
     * @return array<string, string> name => description
     */
    public function artisanCommands(): array
    {
        return collect(Artisan::all())
            ->reject(fn (Command $command, string $name): bool => $command->isHidden() || $this->isUnavailable($name))
            ->map(fn (Command $command): string => $command->getDescription())
            ->sortKeys()
            ->all();
    }

    public function isAvailable(string $command): bool
    {
        return array_key_exists($command, $this->artisanCommands());
    }

    /**
     * Splits typed arguments like a shell would, without running one:
     * whitespace separates arguments, and single or double quotes keep
     * whitespace inside one (a backslash escapes the next character inside
     * double quotes).
     *
     * @return list<string>
     */
    public function tokenize(string $arguments): array
    {
        $tokens = [];
        $current = '';
        $inToken = false;
        $quote = null;
        $length = strlen($arguments);

        for ($i = 0; $i < $length; $i++) {
            $char = $arguments[$i];

            if ($quote !== null) {
                if ($char === $quote) {
                    $quote = null;
                } elseif ($char === '\\' && $quote === '"' && $i + 1 < $length) {
                    $current .= $arguments[++$i];
                } else {
                    $current .= $char;
                }

                continue;
            }

            if ($char === '"' || $char === "'") {
                $quote = $char;
                $inToken = true;
            } elseif (ctype_space($char)) {
                if ($inToken) {
                    $tokens[] = $current;
                    $current = '';
                    $inToken = false;
                }
            } else {
                $current .= $char;
                $inToken = true;
            }
        }

        if ($quote !== null) {
            throw new InvalidArgumentException('Unclosed quote in the arguments.');
        }

        if ($inToken) {
            $tokens[] = $current;
        }

        return $tokens;
    }

    /**
     * The process arguments for an artisan run.
     *
     * @return list<string>
     */
    public function artisanArguments(AdminCommandRun $run): array
    {
        return [
            $this->phpBinary(),
            base_path('artisan'),
            (string) $run->command,
            ...$this->tokenize((string) $run->arguments),
            '--no-interaction',
        ];
    }

    /**
     * The script a PHP run feeds to `php` on standard input: boot the app,
     * enter the tenant if one was chosen, then the submitted code.
     */
    public function phpScript(AdminCommandRun $run): string
    {
        $code = preg_replace('/^\s*<\?php\b/', '', (string) $run->code);
        $autoload = var_export(base_path('vendor/autoload.php'), true);
        $bootstrap = var_export(base_path('bootstrap/app.php'), true);
        $tenant = $run->tenant_id === null
            ? ''
            : 'tenancy()->initialize(\\App\\Models\\Tenant::findOrFail('.var_export($run->tenant_id, true).'));'."\n";

        return "<?php\n"
            ."require {$autoload};\n"
            ."\$app = require {$bootstrap};\n"
            ."\$app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();\n"
            .$tenant
            ."\n".$code."\n";
    }

    /**
     * Runs a queued run and records its output, exit code and status.
     */
    public function run(AdminCommandRun $run): void
    {
        $run->update(['status' => AdminCommandRunStatus::Running, 'started_at' => now(), 'output' => '']);

        $output = '';
        $lastSave = microtime(true);
        $limit = (int) config('admin.command_runner.max_output_bytes');

        $collect = function (string $type, string $chunk) use ($run, &$output, &$lastSave, $limit): void {
            if (strlen($output) < $limit) {
                $output .= substr($chunk, 0, $limit - strlen($output));
            }

            if (microtime(true) - $lastSave >= self::SAVE_INTERVAL) {
                $run->update(['output' => $output]);
                $lastSave = microtime(true);
            }
        };

        try {
            $pending = Process::path(base_path())->timeout((int) config('admin.command_runner.timeout'));

            $result = $run->kind === AdminCommandKind::Artisan
                ? $pending->run($this->artisanArguments($run), $collect)
                : $pending->input($this->phpScript($run))->run([$this->phpBinary()], $collect);

            if ($output === '') {
                $output = substr($result->output().$result->errorOutput(), 0, $limit);
            }

            $exitCode = $result->exitCode();
        } catch (Throwable $e) {
            $output .= ($output === '' ? '' : "\n").'[runner] '.$e->getMessage();
            $exitCode = null;
        }

        if (strlen($output) >= $limit) {
            $output .= "\n[runner] Output cut at ".number_format($limit).' bytes.';
        }

        $run->update([
            'output' => $output,
            'exit_code' => $exitCode,
            'status' => $exitCode === 0 ? AdminCommandRunStatus::Succeeded : AdminCommandRunStatus::Failed,
            'finished_at' => now(),
        ]);
    }

    private function isUnavailable(string $name): bool
    {
        return in_array($name, self::UNAVAILABLE_COMMANDS, true) || str_starts_with($name, 'sail:');
    }

    private function phpBinary(): string
    {
        return config('admin.command_runner.php_binary') ?: php_binary();
    }
}
