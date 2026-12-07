<?php

namespace Tests\Private\Feature;

use App\Models\Tenant;
use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Jobs\Treasury\SyncPropertyTaxLiquidation;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use Database\Factories\TenantFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TenantTestCase;

class AnnulExpiredInvoicesTest extends TenantTestCase
{
    private int $consecutive = 0;

    private function invoice(Carbon $dueDate, array $overrides = []): Invoice
    {
        return Invoice::create([
            'consecutive' => ++$this->consecutive,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => $dueDate,
            ...$overrides,
        ]);
    }

    private function annul(): void
    {
        $this->artisan('treasury:annul-expired-invoices', ['--tenant' => $this->tenant->id])->assertExitCode(0);

        tenancy()->initialize($this->tenant);
    }

    public function test_invoice_due_today_is_still_payable_all_day(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-07 00:30:00'));

        $dueToday = $this->invoice(Carbon::parse('2026-10-07 00:00:00'));
        $dueYesterday = $this->invoice(Carbon::parse('2026-10-06 23:59:59'));

        $this->annul();

        $this->assertNull($dueToday->fresh()->deleted_at);
        $this->assertSoftDeleted('property_tax_invoices', ['id' => $dueYesterday->id]);

        Carbon::setTestNow();
    }

    public function test_annulled_invoices_are_queued_to_annul_their_financiero_liquidation(): void
    {
        Queue::fake();

        $expired = $this->invoice(now()->subDays(3));
        $this->invoice(now()->addDays(3));

        $this->annul();

        Queue::assertPushed(SyncPropertyTaxLiquidation::class, 1);
        Queue::assertPushed(SyncPropertyTaxLiquidation::class, fn ($job) => $job->invoiceConsecutive === $expired->consecutive);
    }

    public function test_invoice_with_a_recent_open_electronic_payment_is_kept(): void
    {
        $invoice = $this->invoice(now()->subDays(3));
        ElectronicPayment::fromPayable($invoice, ['currency' => 'COP', 'status' => TransactionStatus::PROCESSING])->save();

        $this->annul();

        $this->assertNull($invoice->fresh()->deleted_at);
    }

    public function test_abandoned_open_payment_does_not_keep_an_expired_invoice_alive(): void
    {
        $invoice = $this->invoice(now()->subDays(3));
        $payment = ElectronicPayment::fromPayable($invoice, ['currency' => 'COP', 'status' => TransactionStatus::CREATED]);
        $payment->save();
        $payment->forceFill(['updated_at' => now()->subDays(2)])->saveQuietly();

        $this->annul();

        $this->assertSoftDeleted('property_tax_invoices', ['id' => $invoice->id]);
    }

    public function test_a_failing_tenant_does_not_stop_the_others_and_is_reported(): void
    {
        Tenant::withoutEvents(fn () => TenantFactory::new()->create(['id' => (string) Str::ulid(), 'is_active' => true]));
        $expired = $this->invoice(now()->subDays(2));

        $this->artisan('treasury:annul-expired-invoices')->assertExitCode(1);

        tenancy()->initialize($this->tenant);

        $this->assertSoftDeleted('property_tax_invoices', ['id' => $expired->id]);
    }

    public function test_expired_authorized_invoices_are_annulled_and_synced_like_invoices(): void
    {
        Queue::fake();

        $expired = $this->authorizedInvoice(now()->subDays(3));
        $current = $this->authorizedInvoice(now()->addDays(3));
        $paid = $this->authorizedInvoice(now()->subDays(3), ['paid_at' => now()->subDays(4)]);

        $this->annul();

        $this->assertSoftDeleted('property_tax_authorized_invoices', ['id' => $expired->id]);
        $this->assertNull($current->fresh()->deleted_at);
        $this->assertNull($paid->fresh()->deleted_at);
        Queue::assertPushed(SyncPropertyTaxLiquidation::class, 1);
        Queue::assertPushed(SyncPropertyTaxLiquidation::class, fn ($job) => $job->invoiceConsecutive === $expired->consecutive);
    }

    public function test_authorized_invoice_with_a_recent_open_electronic_payment_is_kept(): void
    {
        $expired = $this->authorizedInvoice(now()->subDays(3));
        ElectronicPayment::fromPayable($expired, ['currency' => 'COP', 'status' => TransactionStatus::PROCESSING])->save();

        $this->annul();

        $this->assertNull($expired->fresh()->deleted_at);
    }

    private function authorizedInvoice(Carbon $dueDate, array $overrides = []): AuthorizedInvoice
    {
        return AuthorizedInvoice::create([
            'consecutive' => ++$this->consecutive,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => $dueDate,
            ...$overrides,
        ]);
    }
}
