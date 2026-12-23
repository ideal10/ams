<?php

namespace App\Office\Services\Financiero;

use App\Enums\TenantFeature;
use App\Office\Exceptions\Mipg\Processes\ProcessWriteBlocked;
use Illuminate\Http\Client\RequestException;
use Throwable;

/**
 * Financiero's copy of the processes (`api/quality-processes.php` and
 * `api/quality-processes-save.php`, in its `main` line). Whatever goes wrong
 * is thrown, so nobody goes on as if it had been saved.
 *
 * @phpstan-type Process array{id: int, name: string, classification: string, prefix: string, is_active: bool, ams_id: string|null}
 */
class FinancieroProcesses
{
    public function __construct(private FinancieroApiClient $client) {}

    /**
     * @return array{processes: list<Process>, orphan_documents: list<array{process: string, documents: int}>}
     *
     * @throws ProcessWriteBlocked
     */
    public function all(): array
    {
        $answer = $this->ask(fn (): array => $this->client->get('/quality-processes'));

        if (! is_array($answer['processes'] ?? null)) {
            throw new ProcessWriteBlocked('unavailable');
        }

        return ['processes' => array_values($answer['processes']), 'orphan_documents' => array_values($answer['orphan_documents'] ?? [])];
    }

    /**
     * Makes AMS their owner. From then on Financiero's screens write nothing.
     *
     * @param  list<Process>  $processes  as Financiero sent them, each with its id in AMS
     *
     * @throws ProcessWriteBlocked
     */
    public function handOver(array $processes, string $userDocument): void
    {
        $answer = $this->ask(fn (): array => $this->client->post('/quality-processes-save', ['processes' => $processes, 'user_document' => $userDocument]));

        if (! isset($answer['handed_over'])) {
            throw new ProcessWriteBlocked('unavailable');
        }
    }

    /**
     * @param  array{ams_id: string, name: string, classification: string, prefix: string, is_active: bool}  $process
     * @return int its id in Financiero
     *
     * @throws ProcessWriteBlocked
     */
    public function save(array $process, string $userDocument): int
    {
        $answer = $this->ask(fn (): array => $this->client->post('/quality-processes-save', ['process' => $process, 'user_document' => $userDocument]));

        return is_int($answer['id'] ?? null) ? $answer['id'] : throw new ProcessWriteBlocked('unavailable');
    }

    /**
     * @param  callable(): array<string, mixed>  $question
     * @return array<string, mixed>
     *
     * @throws ProcessWriteBlocked
     */
    private function ask(callable $question): array
    {
        if (! TenantFeature::FinancieroMainLine->active()) {
            throw new ProcessWriteBlocked('unavailable');
        }

        try {
            return $question();
        } catch (RequestException $e) {
            // It says in Spanish why it refused the process.
            if (in_array($e->response->status(), [409, 422], true) && filled($e->response->json('error'))) {
                throw new ProcessWriteBlocked('refused', ['reason' => (string) $e->response->json('error')], $e);
            }

            report($e);

            throw new ProcessWriteBlocked('unavailable', previous: $e);
        } catch (Throwable $e) {
            report($e);

            throw new ProcessWriteBlocked('unavailable', previous: $e);
        }
    }
}
