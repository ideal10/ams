<?php

namespace App\Services\CommandRunner;

use App\Enums\AdminCommandKind;
use App\Enums\AdminCommandRunStatus;
use App\Models\AdminCommandRun;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use InvalidArgumentException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Throwable;

use function Illuminate\Support\php_binary;

/**
 * Runs what Admin users submit to the command runner in a separate PHP
 * process, never inside the web or queue worker process: an artisan command
 * as `php artisan <command> <arguments> --no-interaction`, or a PHP script
 * fed on standard input to a `php` process that boots the app first. No
 * shell is involved, so arguments cannot chain other programs. A script is
 * several artisan commands, one per line, run one after another.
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
     * Options the console application gives every command; the script
     * editor's help leaves them out.
     *
     * @var list<string>
     */
    private const GLOBAL_OPTIONS = ['help', 'silent', 'quiet', 'verbose', 'version', 'ansi', 'no-ansi', 'no-interaction', 'env'];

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
        return collect($this->availableCommands())
            ->map(fn (Command $command): string => $command->getDescription())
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
     * The commands of a script, one per line: blank lines and lines starting
     * with `#` are skipped, and a leading `php artisan ` or `artisan ` is
     * dropped. The arguments are kept as typed; `tokenize()` splits them.
     *
     * @return list<array{line: int, text: string, command: string, arguments: string}>
     */
    public function scriptLines(string $script): array
    {
        $lines = [];

        foreach (preg_split('/\r\n|\r|\n/', $script) as $index => $text) {
            $trimmed = trim($text);

            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            $trimmed = (string) preg_replace('/^(?:php\s+)?artisan\s+/', '', $trimmed);
            preg_match('/^(\S+)\s*(.*)$/s', $trimmed, $parts);

            $lines[] = [
                'line' => $index + 1,
                'text' => $trimmed,
                'command' => $parts[1],
                'arguments' => trim($parts[2]),
            ];
        }

        return $lines;
    }

    /**
     * What is wrong with a script, by line number (0 when the script as a
     * whole is wrong). Empty when every line can run.
     *
     * @return array<int, string>
     */
    public function validateScript(string $script): array
    {
        $lines = $this->scriptLines($script);

        if ($lines === []) {
            return [0 => 'El script no tiene comandos.'];
        }

        $available = $this->artisanCommands();
        $errors = [];

        foreach ($lines as $line) {
            if (! array_key_exists($line['command'], $available)) {
                $errors[$line['line']] = "comando desconocido o no disponible «{$line['command']}»";

                continue;
            }

            try {
                $this->tokenize($line['arguments']);
            } catch (InvalidArgumentException) {
                $errors[$line['line']] = 'comillas sin cerrar en los argumentos';
            }
        }

        return $errors;
    }

    /**
     * What the script editor needs to help with every available command: its
     * description, arguments and options, without the options every command
     * shares (`--help`, `--quiet`, `--env`, ...).
     *
     * @return list<array{name: string, description: string, arguments: list<array<string, mixed>>, options: list<array<string, mixed>>}>
     */
    public function commandHelp(): array
    {
        return collect($this->availableCommands())
            ->map(function (Command $command, string $name): array {
                $definition = $command->getNativeDefinition();
                $global = $command->getApplication()?->getDefinition()->getOptions() ?? [];

                return [
                    'name' => $name,
                    'description' => $command->getDescription(),
                    'arguments' => collect($definition->getArguments())
                        ->map(fn (InputArgument $argument): array => [
                            'name' => $argument->getName(),
                            'description' => $argument->getDescription(),
                            'required' => $argument->isRequired(),
                            'is_array' => $argument->isArray(),
                            'default' => $argument->getDefault(),
                        ])
                        ->values()
                        ->all(),
                    'options' => collect($definition->getOptions())
                        ->reject(fn (InputOption $option, string $optionName): bool => array_key_exists($optionName, $global)
                            || in_array($optionName, self::GLOBAL_OPTIONS, true))
                        ->map(fn (InputOption $option): array => [
                            'name' => $option->getName(),
                            'shortcut' => $option->getShortcut(),
                            'description' => $option->getDescription(),
                            'accepts_value' => $option->acceptValue(),
                            'required' => $option->isValueRequired(),
                            'is_array' => $option->isArray(),
                            'default' => $option->getDefault(),
                        ])
                        ->values()
                        ->all(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Runs a queued run and records its output, exit code and status. A
     * script runs its lines in order and stops at the first one that fails;
     * the timeout covers the whole script.
     */
    public function run(AdminCommandRun $run): void
    {
        $run->update(['status' => AdminCommandRunStatus::Running, 'started_at' => now(), 'output' => '']);

        $output = '';
        $cut = false;
        $streamed = false;
        $lastSave = microtime(true);
        $limit = (int) config('admin.command_runner.max_output_bytes');
        $timeout = (int) config('admin.command_runner.timeout');
        $startedAt = microtime(true);

        // Command output counts against the limit; the runner's own notes
        // and script headers do not, so a cut output still shows its steps.
        $write = function (string $chunk, bool $isNote = false) use ($run, &$output, &$cut, &$lastSave, $limit): void {
            if ($isNote) {
                $output .= ($output === '' || str_ends_with($output, "\n") ? '' : "\n").$chunk;
            } else {
                $room = max(0, $limit - strlen($output));
                $output .= substr($chunk, 0, $room);
                $cut = $cut || strlen($chunk) > $room;
            }

            if (microtime(true) - $lastSave >= self::SAVE_INTERVAL) {
                $run->update(['output' => $output]);
                $lastSave = microtime(true);
            }
        };

        $runProcess = function (array $command, ?string $input, int $seconds) use ($write, &$streamed): ?int {
            $streamed = false;

            try {
                $pending = Process::path(base_path())->timeout($seconds);

                if ($input !== null) {
                    $pending->input($input);
                }

                $result = $pending->run($command, function (string $type, string $chunk) use ($write, &$streamed): void {
                    $streamed = true;
                    $write($chunk);
                });

                if (! $streamed) {
                    $write($result->output().$result->errorOutput());
                }

                return $result->exitCode();
            } catch (Throwable $e) {
                $write('[runner] '.$e->getMessage(), isNote: true);

                return null;
            }
        };

        if ($run->kind === AdminCommandKind::Script) {
            $exitCode = 0;
            $lines = $this->scriptLines((string) $run->code);

            foreach ($lines as $index => $line) {
                $remaining = (int) ceil($timeout - (microtime(true) - $startedAt));

                if ($remaining <= 0) {
                    $write("[runner] The script ran out of time ({$timeout} seconds).", isNote: true);
                    $exitCode = null;
                } else {
                    $write(($index === 0 ? '' : "\n").'$ artisan '.$line['text']."\n", isNote: true);

                    try {
                        $exitCode = $runProcess([
                            $this->phpBinary(),
                            base_path('artisan'),
                            $line['command'],
                            ...$this->tokenize($line['arguments']),
                            '--no-interaction',
                        ], null, $remaining);
                    } catch (InvalidArgumentException $e) {
                        $write('[runner] '.$e->getMessage(), isNote: true);
                        $exitCode = null;
                    }
                }

                if ($exitCode !== 0) {
                    $skipped = count($lines) - $index - 1;
                    $write(
                        "[runner] Stopped at line {$line['line']}"
                            .($exitCode === null ? '' : " (exit code {$exitCode})")
                            .($skipped > 0 ? "; {$skipped} remaining ".str('line')->plural($skipped).' skipped.' : '.'),
                        isNote: true,
                    );

                    break;
                }
            }
        } elseif ($run->kind === AdminCommandKind::Artisan) {
            $exitCode = $runProcess($this->artisanArguments($run), null, $timeout);
        } else {
            $exitCode = $runProcess([$this->phpBinary()], $this->phpScript($run), $timeout);
        }

        if ($cut) {
            $output .= "\n[runner] Output cut at ".number_format($limit).' bytes.';
        }

        $run->update([
            'output' => $output,
            'exit_code' => $exitCode,
            'status' => $exitCode === 0 ? AdminCommandRunStatus::Succeeded : AdminCommandRunStatus::Failed,
            'finished_at' => now(),
        ]);
    }

    /**
     * The artisan commands that can be run, by name.
     *
     * @return array<string, Command>
     */
    private function availableCommands(): array
    {
        return collect(Artisan::all())
            ->reject(fn (Command $command, string $name): bool => $command->isHidden() || $this->isUnavailable($name))
            ->sortKeys()
            ->all();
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
