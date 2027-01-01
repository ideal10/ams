<?php

namespace Tests\Office\Feature;

use App\Models\Tenant;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Support\LocalDate;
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
        // 23:30 in Bogotá on October 7th, which is already the 8th in UTC.
        Carbon::setTestNow(Carbon::parse('2026-10-08 04:30:00'));

        $dueToday = $this->invoice(Carbon::instance(LocalDate::endOfDay('2026-10-07')));
        $dueYesterday = $this->invoice(Carbon::instance(LocalDate::endOfDay('2026-10-06')));

        $this->annul();

        $this->assertNull($dueToday->fresh()->annulled_at);
        $this->assertTrue($dueYesterday->fresh()->isAnnulled());

        Carbon::setTestNow();
    }

    public function test_annulled_invoices_bring_their_financiero_copy_in_line(): void
    {
        Queue::fake();

        $expired = $this->invoice(now()->subDays(3));
        $this->invoice(now()->addDays(3));

        $this->annul();

        Queue::assertPushed(ProcessFinancieroPosting::class, 1);
        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job): bool => $job->posting->idempotency_key === "invoice:{$expired->consecutive}:sync:1");
    }

    public function test_invoice_with_a_recent_open_electronic_payment_is_kept(): void
    {
        $invoice = $this->invoice(now()->subDays(3));
        ElectronicPayment::fromPayable($invoice, ['currency' => 'COP', 'status' => TransactionStatus::PROCESSING])->save();

        $this->annul();

        $this->assertNull($invoice->fresh()->annulled_at);
    }

    public function test_abandoned_open_payment_does_not_keep_an_expired_invoice_alive(): void
    {
        $invoice = $this->invoice(now()->subDays(3));
        $payment = ElectronicPayment::fromPayable($invoice, ['currency' => 'COP', 'status' => TransactionStatus::CREATED]);
        $payment->save();
        $payment->forceFill(['updated_at' => now()->subDays(2)])->saveQuietly();

        $this->annul();

        $this->assertTrue($invoice->fresh()->isAnnulled());
    }

    public function test_a_failing_tenant_does_not_stop_the_others_and_is_reported(): void
    {
        Tenant::withoutEvents(fn () => TenantFactory::new()->create(['id' => (string) Str::ulid(), 'is_active' => true]));
        $expired = $this->invoice(now()->subDays(2));

        $this->artisan('treasury:annul-expired-invoices')->assertExitCode(1);

        tenancy()->initialize($this->tenant);

        $this->assertTrue($expired->fresh()->isAnnulled());
    }

    public function test_expired_authorized_invoices_are_annulled_and_synced_like_invoices(): void
    {
        Queue::fake();

        $expired = $this->authorizedInvoice(now()->subDays(3));
        $current = $this->authorizedInvoice(now()->addDays(3));
        $paid = $this->authorizedInvoice(now()->subDays(3), ['paid_at' => now()->subDays(4)]);

        $this->annul();

        $this->assertTrue($expired->fresh()->isAnnulled());
        $this->assertNull($current->fresh()->annulled_at);
        $this->assertNull($paid->fresh()->annulled_at);
        Queue::assertPushed(ProcessFinancieroPosting::class, 1);
        Queue::assertPushed(ProcessFinancieroPosting::class, fn (ProcessFinancieroPosting $job): bool => $job->posting->idempotency_key === "invoice:{$expired->consecutive}:sync:1");
    }

    public function test_authorized_invoice_with_a_recent_open_electronic_payment_is_kept(): void
    {
        $expired = $this->authorizedInvoice(now()->subDays(3));
        ElectronicPayment::fromPayable($expired, ['currency' => 'COP', 'status' => TransactionStatus::PROCESSING])->save();

        $this->annul();

        $this->assertNull($expired->fresh()->annulled_at);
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
