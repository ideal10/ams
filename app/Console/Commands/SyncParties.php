<?php

namespace App\Console\Commands;

use App\Enums\TenantFeature;
use App\Models\Tenant;
use App\Office\Services\Parties\PartySynchronizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Copies into `parties` what changed in Financiero's `terceros` (see
 * `PartySynchronizer::synchronize()`). Tenants with `parties` off, or whose
 * Financiero does not share its third parties, are skipped.
 */
class SyncParties extends Command
{
    protected $signature = 'parties:sync
        {--tenant= : Only process the given tenant ID (defaults to all active tenants)}';

    protected $description = 'Copy into parties the third parties that changed in Financiero';

    public function handle(PartySynchronizer $synchronizer): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::where('is_active', true)->get();

        $failed = 0;

        foreach ($tenants as $tenant) {
            if (! TenantFeature::Parties->active($tenant)) {
                $this->line("{$tenant->id}: skipped, parties is off");

                continue;
            }

            try {
                tenancy()->initialize($tenant);

                if (! $synchronizer->isAvailable()) {
                    $this->line("{$tenant->id}: skipped, its Financiero does not share its third parties");

                    continue;
                }

                $summary = $synchronizer->synchronize();

                $this->info("{$tenant->id}: {$summary['checked']} compared, {$summary['updated']} updated, {$summary['linked']} linked");
            } catch (Throwable $e) {
                $failed++;

                Log::error("Synchronizing parties failed for tenant {$tenant->id}", ['exception' => $e]);
                $this->error("{$tenant->id}: {$e->getMessage()}");
            } finally {
                tenancy()->end();
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
