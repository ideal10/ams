<?php

namespace App\Console\Commands;

use App\Enums\TenantFeature;
use App\Models\Tenant;
use App\Office\Models\Treasury\Ledger\LedgerEvent;
use App\Office\Services\Treasury\Ledger\LedgerOutbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Records in the treasury ledger what it still owes: events that failed, and
 * events whose process died between the payment's commit and the ledger. Sends
 * nothing to Financiero. Idempotent: recorded events are skipped, and an event
 * is recorded and marked in one transaction.
 */
class RepairTreasuryLedger extends Command
{
    protected $signature = 'treasury:repair-ledger
        {--tenant= : Only process the given tenant ID (defaults to all active tenants)}';

    protected $description = 'Record in the treasury ledger the payments and documents it could not record before';

    public function handle(LedgerOutbox $outbox): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::where('is_active', true)->get();

        $incomplete = false;

        foreach ($tenants as $tenant) {
            if (! TenantFeature::TreasuryLedger->active($tenant)) {
                $this->line("{$tenant->id}: skipped, ".TenantFeature::TreasuryLedger->value.' is off');

                continue;
            }

            try {
                tenancy()->initialize($tenant);

                $before = LedgerEvent::query()->unrecorded()->count();

                LedgerEvent::query()->unrecorded()->distinct()->pluck('stream')
                    ->each(fn (string $stream) => $outbox->process($stream));

                $left = LedgerEvent::query()->unrecorded()->count();
                $incomplete = $incomplete || $left > 0;

                $this->info("{$tenant->id}: ".max(0, $before - $left)." ledger event(s) recorded, {$left} left");
            } catch (Throwable $e) {
                $incomplete = true;

                Log::error("Repairing the treasury ledger failed for tenant {$tenant->id}", ['exception' => $e]);
                $this->error("{$tenant->id}: {$e->getMessage()}");
            } finally {
                tenancy()->end();
            }
        }

        return $incomplete ? self::FAILURE : self::SUCCESS;
    }
}
