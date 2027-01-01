<?php

namespace App\Office\Services\Financiero;

use App\Office\Exceptions\Mipg\Processes\ProcessWriteBlocked;
use App\Office\Services\Financiero\Bridge\BridgeAnswer;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\Bridge\BridgeHealth;
use App\Office\Services\Financiero\Bridge\Messages\QualityProcessesSave;
use Throwable;

/**
 * Financiero's copy of the processes (`api/quality-processes.php` and
 * `api/quality-processes-save.php`). Whatever goes wrong is thrown, so nobody
 * goes on as if it had been saved.
 *
 * Reading them works with any Financiero that has the endpoint. Writing them
 * needs one that says it takes them (`QualityProcessesSave::CAPABILITY`).
 *
 * @phpstan-type Process array{id: int, name: string, classification: string, prefix: string, is_active: bool, ams_id: string|null}
 */
class FinancieroProcesses
{
    public function __construct(private FinancieroApiClient $client, private BridgeHealth $health) {}

    /**
     * @return array{processes: list<Process>, orphan_documents: list<array{process: string, documents: int}>}
     *
     * @throws ProcessWriteBlocked
     */
    public function all(): array
    {
        try {
            $answer = $this->client->get('/quality-processes');
        } catch (Throwable $e) {
            report($e);

            throw new ProcessWriteBlocked('unavailable', previous: $e);
        }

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
        $answer = $this->send(new QualityProcessesSave(processes: $processes, userDocument: $userDocument));

        if (! isset($answer->body['handed_over'])) {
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
        $id = $this->send(new QualityProcessesSave(process: $process, userDocument: $userDocument))->body['id'] ?? null;

        return is_int($id) ? $id : throw new ProcessWriteBlocked('unavailable');
    }

    /**
     * @return BridgeAnswer one that is done
     *
     * @throws ProcessWriteBlocked
     */
    private function send(QualityProcessesSave $message): BridgeAnswer
    {
        $financiero = $this->health->ensureKnown();

        if (! $financiero->supports($message::CAPABILITY)) {
            // One that never answered may well take them.
            throw new ProcessWriteBlocked($financiero->contract === null ? 'unavailable' : 'financiero_without_processes');
        }

        $answer = $this->client->send($message);

        if ($answer->isDone()) {
            return $answer;
        }

        // It says in Spanish why it refused the process.
        if ($answer->isData()) {
            throw new ProcessWriteBlocked('refused', ['reason' => $answer->message]);
        }

        report($failure = new BridgeException($answer));

        throw new ProcessWriteBlocked('unavailable', previous: $failure);
    }
}
