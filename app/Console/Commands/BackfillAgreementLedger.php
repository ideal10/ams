<?php

namespace App\Console\Commands;

use App\Enums\TenantFeature;
use App\Models\Tenant;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Services\Treasury\Ledger\AgreementLedger;
use App\Office\Services\Treasury\Ledger\LedgerOutbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Brings the agreements made before the ledger into it (`AgreementLedger::sync()`):
 * charges each one and replays its abonos oldest first, so each is split over
 * what was owed when it was made. Sends nothing to Financiero. Idempotent:
 * recorded events are skipped. A new abono on an agreement not yet in the
 * ledger does the same for its agreement first, so running this is only
 * needed to see older agreements' progress before their next abono.
 */
class BackfillAgreementLedger extends Command
{
    protected $signature = 'treasury:backfill-agreement-ledger
        {--tenant= : Only process the given tenant ID (defaults to all active tenants)}';

    protected $description = 'Charge the agreements made before the treasury ledger and replay their abonos into it';

    public function handle(AgreementLedger $ledger, LedgerOutbox $outbox): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::where('is_active', true)->get();

        $failed = 0;

        foreach ($tenants as $tenant) {
            if (! TenantFeature::TreasuryLedger->active($tenant)) {
                $this->line("{$tenant->id}: skipped, ".TenantFeature::TreasuryLedger->value.' is off');

                continue;
            }

            try {
                tenancy()->initialize($tenant);

                $count = 0;

                Agreement::withTrashed()->lazyById()->each(function (Agreement $agreement) use ($ledger, $outbox, $tenant, &$count, &$failed): void {
                    // What the outbox still holds goes first, so the replay does not get ahead of it.
                    if (! $outbox->process(LedgerOutbox::stream($agreement))) {
                        $failed++;
                        $this->error("{$tenant->id}: agreement {$agreement->consecutive} has ledger events that could not be recorded");

                        return;
                    }

                    DB::transaction(fn () => $ledger->sync($agreement));

                    $count++;
                });

                $this->info("{$tenant->id}: {$count} agreement(s) in the ledger");
            } catch (Throwable $e) {
                $failed++;

                Log::error("Backfilling the agreement ledger failed for tenant {$tenant->id}", ['exception' => $e]);
                $this->error("{$tenant->id}: {$e->getMessage()}");
            } finally {
                tenancy()->end();
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
