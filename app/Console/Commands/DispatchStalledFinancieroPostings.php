<?php

namespace App\Console\Commands;

use App\Enums\TenantFeature;
use App\Models\Tenant;
use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Services\Financiero\Bridge\BridgeHealth;
use App\Office\Services\Treasury\Financiero\FinancieroPostingDispatcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Keeps the Financiero postings moving: asks each Financiero what it can take,
 * tries again the message that paused an entity, releases the ones that waited
 * for a newer Financiero, and queues the ones no worker is sending: past their
 * time (their job was lost, e.g. on a deploy) or processing for too long (the
 * worker died). Failed postings are left to staff, who retry them from the
 * postings screen.
 */
class DispatchStalledFinancieroPostings extends Command
{
    /** Minutes an answer about Financiero's health is trusted. */
    private const HEALTH_MINUTES = 5;

    protected $signature = 'treasury:dispatch-stalled-postings
        {--tenant= : Only process the given tenant ID (defaults to all active tenants)}
        {--minutes=10 : How long a posting may be past its time before it is queued again}';

    protected $description = 'Send the Financiero postings that wait, are paused or lost their queue job';

    public function handle(BridgeHealth $health, FinancieroPostingDispatcher $dispatcher): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::where('is_active', true)->get();

        $failed = 0;

        foreach ($tenants as $tenant) {
            if (! TenantFeature::FinancieroPostingLog->active($tenant)) {
                $this->line("{$tenant->id}: skipped, ".TenantFeature::FinancieroPostingLog->value.' is off');

                continue;
            }

            try {
                tenancy()->initialize($tenant);

                if (! FinancieroBridgeState::current()->checked_at?->gt(now()->subMinutes(self::HEALTH_MINUTES))) {
                    $health->refresh();
                }

                $dispatcher->probe();
                $released = $dispatcher->releaseWaiting();
                $dispatched = $dispatcher->dispatchDue((int) $this->option('minutes'));

                $this->info("{$tenant->id}: {$dispatched} stalled posting(s) queued, {$released} released");
            } catch (Throwable $e) {
                $failed++;

                Log::error("Queuing stalled Financiero postings failed for tenant {$tenant->id}", ['exception' => $e]);
                $this->error("{$tenant->id}: {$e->getMessage()}");
            } finally {
                tenancy()->end();
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
