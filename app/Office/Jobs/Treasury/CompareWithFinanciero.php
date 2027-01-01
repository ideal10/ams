<?php

namespace App\Office\Jobs\Treasury;

use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Services\Financiero\BridgeRecords;
use App\Office\Services\Treasury\Financiero\Comparison\Comparison;
use App\Office\Services\Treasury\Financiero\Comparison\FinancieroComparison;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One part of an entity's nightly comparison with Financiero; the next one
 * follows when it ends well. Comparing again changes nothing, so one that
 * fails is tried again, and what is left of that night waits for the next.
 */
class CompareWithFinanciero implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> Seconds */
    public array $backoff = [300, 1800];

    /** It reads every record, page by page. */
    public int $timeout = 3600;

    public int $uniqueFor = 14400;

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
