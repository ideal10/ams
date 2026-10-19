<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Jobs\Treasury\SyncPropertyTaxLiquidation;
use App\Private\Models\Treasury\PropertyTax\Invoice;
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

    protected $description = 'Annul (soft delete) unpaid property tax invoices whose payment due date has passed';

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
                $this->expiredInvoices()->lazyById()->each(function (Invoice $invoice) use (&$annulled, $consecutives): void {
                    $invoice->delete();
                    $consecutives->push($invoice->consecutive);
                    $annulled++;
                });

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

    /**
     * An invoice stays payable through its whole due date, so only invoices due
     * before today expire, and one with a recent, still-open electronic payment
     * is left alone until that payment settles.
     */
    private function expiredInvoices()
    {
        $openStatuses = collect(TransactionStatus::cases())
            ->filter(fn (TransactionStatus $status) => $status->isOpen())
            ->map(fn (TransactionStatus $status) => $status->value)
            ->all();

        return Invoice::query()
            ->whereNull('paid_at')
            ->whereDate('due_date', '<', today())
            ->whereDoesntHave('electronicPayments', fn ($payments) => $payments
                ->whereIn('status', $openStatuses)
                ->where('updated_at', '>=', now()->subHours(self::OPEN_PAYMENT_GRACE_HOURS)));
    }
}
