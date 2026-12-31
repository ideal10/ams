<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Office\Jobs\Treasury\BridgeMaintenance;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Queues each entity's `BridgeMaintenance`, which keeps its postings moving.
 * It only queues: a Financiero that does not answer must not hold the other
 * entities back.
 */
class MaintainFinancieroBridge extends Command
{
    protected $signature = 'financiero:maintain
        {--tenant= : Only process the given tenant ID (defaults to all active tenants)}';

    protected $aliases = ['treasury:dispatch-stalled-postings'];

    protected $description = 'Queue the upkeep of every entity\'s bridge with Financiero';

    public function handle(): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::where('is_active', true)->get();

        $failed = 0;

        foreach ($tenants as $tenant) {
            try {
                tenancy()->initialize($tenant);

                BridgeMaintenance::dispatch($tenant->id);
            } catch (Throwable $e) {
                $failed++;

                Log::error("Queuing the Financiero bridge maintenance failed for tenant {$tenant->id}", ['exception' => $e]);
                $this->error("{$tenant->id}: {$e->getMessage()}");
            } finally {
                tenancy()->end();
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
