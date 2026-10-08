<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Jobs\Treasury\PostElectronicPaymentVoucher;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Services\Financiero\Treasury\FinancieroElectronicPaymentVoucher;
use Illuminate\Console\Command;

class ListUnpostedVouchers extends Command
{
    protected $signature = 'treasury:list-unposted-vouchers
        {--tenant= : Only inspect the given tenant ID (defaults to all active tenants)}';

    protected $description = 'List succeeded electronic payments whose Financiero voucher was never accepted, and payments that left SUCCEEDED after one was posted';

    public function handle(): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::where('is_active', true)->get();

        $rows = [];

        foreach ($tenants as $tenant) {
            tenancy()->initialize($tenant);

            try {
                ElectronicPayment::query()->with('payable')->lazy()->each(function (ElectronicPayment $payment) use ($tenant, &$rows) {
                    if (! FinancieroElectronicPaymentVoucher::supports($payment->payable)) {
                        return;
                    }

                    $posted = $this->voucherWasPosted($payment);
                    $succeeded = $payment->status === TransactionStatus::SUCCEEDED;

                    if ($succeeded && ! $posted) {
                        $rows[] = [$tenant->id, $payment->id, $payment->status->value, 'voucher not posted'];
                    } elseif (! $succeeded && $posted) {
                        $rows[] = [$tenant->id, $payment->id, $payment->status->value, 'voucher posted but payment no longer succeeded (needs reversal)'];
                    }
                });
            } finally {
                tenancy()->end();
            }
        }

        if ($rows === []) {
            $this->info('Every succeeded electronic payment has its Financiero voucher.');

            return self::SUCCESS;
        }

        $this->table(['Tenant', 'Electronic payment', 'Status', 'Problem'], $rows);

        return self::FAILURE;
    }

    private function voucherWasPosted(ElectronicPayment $payment): bool
    {
        return collect($payment->service_data ?? [])
            ->where('action', PostElectronicPaymentVoucher::SERVICE_DATA_ACTION)
            ->contains(fn (array $entry) => ($entry['data']['posted'] ?? false) === true);
    }
}
