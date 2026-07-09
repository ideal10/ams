<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use Illuminate\Console\Command;

class AnnulExpiredInvoices extends Command
{
    protected $signature = 'treasury:annul-expired-invoices
        {--tenant= : Only process the given tenant ID (defaults to all active tenants)}';

    protected $description = 'Annul (soft delete) unpaid property tax invoices whose payment due date has passed';

    public function handle(): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::where('is_active', true)->get();

        foreach ($tenants as $tenant) {
            tenancy()->initialize($tenant);

            $annulled = Invoice::query()
                ->whereNull('paid_at')
                ->where('due_date', '<', now())
                ->delete();

            $this->info("{$tenant->id}: {$annulled} expired invoice(s) annulled");

            tenancy()->end();
        }

        return self::SUCCESS;
    }
}
