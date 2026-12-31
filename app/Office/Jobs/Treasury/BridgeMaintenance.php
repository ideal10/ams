<?php

namespace App\Office\Jobs\Treasury;

use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Services\Financiero\Bridge\BridgeHealth;
use App\Office\Services\Financiero\Bridge\Messages\OutboxFlush;
use App\Office\Services\Financiero\FinancieroApiClient;
use App\Office\Services\Treasury\Financiero\FinancieroPostingDispatcher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Keeps an entity's bridge with Financiero moving; `financiero:maintain`
 * queues it every minute. It asks Financiero what it can take, tries again the
 * message that paused the entity, releases the ones that waited for a newer
 * Financiero, queues the ones no worker is sending (their job was lost, or the
 * worker died) and has Financiero send what it owes AMS. Failed postings are
 * left to staff.
 *
 * It runs on the worker that sends the postings, so that what it writes in
 * `worker_seen_at` proves that worker is alive.
 */
class BridgeMaintenance implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Minutes an answer about Financiero's health is trusted. */
    private const int HEALTH_MINUTES = 5;

    public int $tries = 1;

    public int $timeout = 90;

    /** Seconds after which one that never ran no longer stops the next. */
    public int $uniqueFor = 300;

    /**
     * @param  string  $tenantId  whose bridge it is: the lock that keeps it unique is not the tenant's own
     */
    public function __construct(public string $tenantId)
    {
        $this->onQueue(ProcessFinancieroPosting::QUEUE);
    }

    public function uniqueId(): string
    {
        return $this->tenantId;
    }

    public function handle(BridgeHealth $health, FinancieroPostingDispatcher $dispatcher, FinancieroApiClient $client): void
    {
        $state = FinancieroBridgeState::current();
        $state->update(['worker_seen_at' => now()]);

        if (! $state->checked_at?->gt(now()->subMinutes(self::HEALTH_MINUTES))) {
            $health->refresh();
        }

        $dispatcher->probe();
        $dispatcher->releaseWaiting();
        $dispatcher->dispatchDue();

        $this->flushOutbox($client);
    }

    /**
     * Also while the entity is paused: that is about what AMS sends.
     */
    private function flushOutbox(FinancieroApiClient $client): void
    {
        $message = new OutboxFlush;
        $state = FinancieroBridgeState::current();

        if (! $state->supports($message::CAPABILITY)) {
            return;
        }

        $answer = $client->send($message);

        $state->update(['health' => [
            ...($state->health ?? []),
            'outbox' => $answer->isDone()
                ? array_intersect_key($answer->body ?? [], array_flip(['sent', 'failed', 'pending', 'oldest_at']))
                : [...($state->health['outbox'] ?? []), 'error' => $answer->message],
        ]]);
    }
}
