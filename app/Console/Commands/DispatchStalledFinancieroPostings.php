<?php

namespace App\Console\Commands;

use App\Enums\TenantFeature;
use App\Models\Tenant;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Queues again the Financiero postings no worker is sending: pending for a
 * while (their job was lost, e.g. on a deploy) or processing for too long (the
 * worker died). Failed postings are left to the queue's own retries and to
 * staff, who retry them from the postings screen.
 */
class DispatchStalledFinancieroPostings extends Command
{
    protected $signature = 'treasury:dispatch-stalled-postings
        {--tenant= : Only process the given tenant ID (defaults to all active tenants)}
        {--minutes=10 : How long a posting may stay pending before it is queued again}';

    protected $description = 'Queue again the Financiero postings whose queue job was lost or whose worker died';

    public function handle(): int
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

                $dispatched = 0;

                FinancieroPosting::query()
                    ->stalled((int) $this->option('minutes'))
                    ->lazyById()
                    ->each(function (FinancieroPosting $posting) use (&$dispatched): void {
                        ProcessFinancieroPosting::dispatch($posting);
                        $dispatched++;
                    });

                $this->info("{$tenant->id}: {$dispatched} stalled posting(s) queued");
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
