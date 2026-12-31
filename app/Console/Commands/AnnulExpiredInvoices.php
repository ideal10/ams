<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Office\Exceptions\Treasury\DocumentAnnulmentException;
use App\Office\Jobs\Treasury\SyncPropertyTaxLiquidation;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Support\Treasury\PropertyTax\InvoiceSeries;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class AnnulExpiredInvoices extends Command
{
    /**
     * How long an unfinished electronic payment keeps its invoice alive. Past
     * this, an abandoned checkout no longer blocks the annulment.
     */
    private const OPEN_PAYMENT_GRACE_HOURS = 24;

    protected $signature = 'treasury:annul-expired-invoices
        {--tenant= : Only process the given tenant ID (defaults to all active tenants)}';

    protected $description = 'Annul unpaid property tax invoices whose payment due date has passed';

    public function handle(): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::where('is_active', true)->get();

        $failed = 0;

        foreach ($tenants as $tenant) {
            try {
                tenancy()->initialize($tenant);

                // Per model (not a bulk delete) so each annulment reaches the audit trail.
                $annulled = 0;
                $consecutives = collect();
                // Regular and authorized invoices expire alike.
                foreach (InvoiceSeries::expiredQueries(self::OPEN_PAYMENT_GRACE_HOURS) as $expired) {
                    $expired->lazyById()->each(function (Invoice|AuthorizedInvoice $invoice) use (&$annulled, $consecutives): void {
                        try {
                            $invoice->annul();
                        } catch (DocumentAnnulmentException) {
                            // Paid, or being paid, since the query ran.
                            return;
                        }

                        $consecutives->push($invoice->consecutive);
                        $annulled++;
                    });
                }

                $consecutives->each(fn (int $consecutive) => SyncPropertyTaxLiquidation::dispatch($consecutive));

                $this->info("{$tenant->id}: {$annulled} expired invoice(s) annulled");
            } catch (Throwable $e) {
                $failed++;

                Log::error("Annulling expired invoices failed for tenant {$tenant->id}", ['exception' => $e]);
                $this->error("{$tenant->id}: {$e->getMessage()}");
            } finally {
                tenancy()->end();
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
