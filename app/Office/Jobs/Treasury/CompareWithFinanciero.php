<?php

namespace App\Office\Jobs\Treasury;

use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Services\Financiero\BridgeRecords;
use App\Office\Services\Treasury\Financiero\Comparison\Comparison;
use App\Office\Services\Treasury\Financiero\Comparison\FinancieroComparison;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * One part of an entity's nightly comparison with Financiero; the next one
 * follows when it ends well. Comparing again changes nothing, so one that
 * fails is tried again, and what is left of that night waits for the next.
 *
 * It may take long, on the workers that send the messages: one runs at a time
 * for all the entities, and the other workers are free meanwhile.
 */
class CompareWithFinanciero implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Waiting for its turn is not a failure, so these are counted apart from its tries. */
    public int $maxExceptions = 3;

    /** @var list<int> Seconds */
    public array $backoff = [300, 1800];

    /** It reads every record, page by page. */
    public int $timeout = 3600;

    public int $uniqueFor = 14400;

    /** Seconds before it asks again whether it is its turn. */
    private const int TURN_SECONDS = 60;

    /**
     * @param  string  $tenantId  whose bridge it is: the lock that keeps it unique is not the tenant's own
     * @param  class-string<Comparison>  $part
     */
    public function __construct(public string $tenantId, public string $part = FinancieroComparison::PARTS[0])
    {
        $this->onQueue(ProcessFinancieroPosting::QUEUE);
    }

    public function uniqueId(): string
    {
        return "{$this->tenantId}:{$this->part}";
    }

    public function retryUntil(): CarbonInterface
    {
        return now()->addSeconds($this->uniqueFor);
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('turn'))->releaseAfter(self::TURN_SECONDS)->expireAfter($this->timeout + self::TURN_SECONDS)];
    }

    public function handle(FinancieroComparison $comparison): void
    {
        if (! FinancieroBridgeState::current()->supports(BridgeRecords::CAPABILITY)) {
            return;
        }

        $comparison->record($this->part);

        $next = FinancieroComparison::PARTS[array_search($this->part, FinancieroComparison::PARTS, true) + 1] ?? null;

        if ($next !== null) {
            self::dispatch($this->tenantId, $next);
        }
    }
}
