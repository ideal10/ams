<?php

namespace Tests\Private\Feature;

use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Jobs\Treasury\PostElectronicPaymentVoucher;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Tests\TenantTestCase;

class ListUnpostedVouchersTest extends TenantTestCase
{
    private function succeededInvoicePayment(): ElectronicPayment
    {
        $invoice = Invoice::create([
            'property_id' => PropertyFactory::new()->create()->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addMonth(),
        ]);

        return ElectronicPayment::create([
            'status' => 'succeeded',
            'amount' => 1000,
            'currency' => 'COP',
            'payable_id' => $invoice->id,
            'payable_type' => (new Invoice)->getMorphClass(),
        ]);
    }

    public function test_list_command_reports_unposted_and_reversible_vouchers(): void
    {
        $unposted = $this->succeededInvoicePayment();

        $this->artisan('treasury:list-unposted-vouchers', ['--tenant' => $this->tenant->id])
            ->expectsOutputToContain($unposted->id)
            ->assertExitCode(1);

        tenancy()->initialize($this->tenant);
        $unposted->insertServiceData(PostElectronicPaymentVoucher::SERVICE_DATA_ACTION, ['posted' => true]);
        $unposted->save();

        $this->artisan('treasury:list-unposted-vouchers', ['--tenant' => $this->tenant->id])->assertExitCode(0);

        tenancy()->initialize($this->tenant);
        $unposted->forceFill(['status' => TransactionStatus::CANCELLED])->save();

        $this->artisan('treasury:list-unposted-vouchers', ['--tenant' => $this->tenant->id])
            ->expectsOutputToContain('needs reversal')
            ->assertExitCode(1);
    }
}
