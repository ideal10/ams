<?php

namespace App\Console\Commands;

use App\Office\Services\Financiero\Bridge\Contract;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Starts a new message to Financiero: its class, what builds it, its example
 * file and its test. Says what is left to do by hand.
 */
class MakeBridgeMessage extends Command
{
    protected $signature = 'make:bridge-message {name : The class of the message, like PropertyAppraisal}';

    protected $description = 'Create a message to Financiero with its handler, example file and test';

    public function handle(): int
    {
        $class = Str::studly($this->argument('name'));
        $type = Str::snake($class);

        if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $class) !== 1) {
            $this->error('The name must be that of a class.');

            return self::INVALID;
        }

        $files = [
            app_path("Office/Services/Financiero/Bridge/Messages/{$class}.php") => $this->stub('bridge-message', $class, $type),
            app_path("Office/Services/Treasury/Financiero/Handlers/{$class}Handler.php") => $this->stub('bridge-message-handler', $class, $type),
            base_path(RefreshFinancieroContract::EXAMPLES."/{$type}.json") => $this->example($type),
            base_path("tests/Office/Feature/FinancieroBridge/{$class}Test.php") => $this->stub('bridge-message-test', $class, $type),
        ];

        foreach (array_keys($files) as $path) {
            if (File::exists($path)) {
                $this->error("{$path} is already there.");

                return self::FAILURE;
            }
        }

        foreach ($files as $path => $content) {
            File::ensureDirectoryExists(dirname($path));
            File::put($path, $content);
            $this->info(Str::after($path, base_path().'/'));
        }

        $this->line('Now:');
        $this->line("  1. Write the fields in {$class}, its example and its handler, and add its own refusals to the example.");
        $this->line("  2. Add {$class} to Contract::MESSAGES, and {$class}Handler to FinancieroPostingHandlers.");
        $this->line('  3. Run financiero:refresh-contract, and copy the example files and the digest to Financiero.');
        $this->line("  4. Write api/{$this->endpoint($type)}.php in Financiero, and report {$type} in its health.");

        return self::SUCCESS;
    }

    private function stub(string $name, string $class, string $type): string
    {
        return strtr(File::get(__DIR__."/stubs/{$name}.stub"), ['{{ class }}' => $class, '{{ type }}' => $type, '{{ endpoint }}' => $this->endpoint($type)]);
    }

    private function endpoint(string $type): string
    {
        return str_replace('_', '-', $type);
    }

    /**
     * With the refusals any message may get, as the other examples have them.
     */
    private function example(string $type): string
    {
        $request = ['document_id' => '01JGF0000000000000000000ID'];
        $refused = fn (string $name, int $status, string $code, string $message): array => [
            'name' => $name,
            'status' => $status,
            'body' => ['ok' => false, 'outcome' => null, 'code' => $code, 'retryable' => str_starts_with($code, 'temporary.'), 'message' => $message],
        ];
        $recorded = fn (bool $isReplayed): array => [
            'name' => $isReplayed ? 'replayed' : 'recorded',
            'status' => 200,
            'body' => ['ok' => true, 'outcome' => 'recorded', 'code' => null, 'retryable' => false, 'message' => 'Guardado.', 'replayed' => $isReplayed],
        ];

        return json_encode([
            'message' => $type,
            'contract' => Contract::VERSION,
            'direction' => 'ams_to_financiero',
            'method' => 'POST',
            'path' => '/api/'.$this->endpoint($type),
            'headers' => ['Idempotency-Key' => "{$type}:01JGF0000000000000000000ID:0", 'X-Bridge-Contract' => (string) Contract::VERSION, 'X-Correlation-Id' => '01JGF0000000000000000000CR'],
            'request' => $request,
            'content_hash' => Contract::hash($request),
            'answers' => [
                $recorded(false),
                $recorded(true),
                $refused('token_missing', 401, 'config.token_missing', 'La solicitud llegó sin token.'),
                $refused('token_invalid', 403, 'config.token_invalid', 'El token no es el de esta entidad.'),
                $refused('payload_invalid', 422, 'data.payload_invalid', 'Falta un dato obligatorio.'),
                $refused('idempotency_conflict', 409, 'data.idempotency_conflict', 'Este mensaje ya se recibió con otro contenido.'),
                $refused('internal', 500, 'temporary.internal', 'Error inesperado.'),
                $refused('database_unavailable', 503, 'temporary.database_unavailable', 'La base de datos no está disponible.'),
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    }
}
