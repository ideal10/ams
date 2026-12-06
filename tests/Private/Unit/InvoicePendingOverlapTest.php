<?php

namespace Tests\Private\Unit;

use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Exceptions\Treasury\PropertyTaxPendingInvoiceOverlapException;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Tests\TenantTestCase;

class InvoicePendingOverlapTest extends TenantTestCase
{
    protected function makeBillableProperty(): Property
    {
        $property = PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => now()->year])
            ->hasRecords(1, fn () => ['fiscal_year' => now()->year, 'appraisal_value' => 10000])
            ->create();

        $statute = Statute::create([
            'name' => 'Test statute',
            'applies_from_year' => 2026,
        ]);

        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        return $property;
    }

    protected function generateInvoice(Property $property, bool $skip_check = false): Invoice
    {
        $invoice = app(PropertyTaxDocumentGenerationService::class)->generateAndPersistInvoiceForProperty(
            property: $property,
            interest_enabled: false,
            skip_pending_overlap_check: $skip_check,
        );

        // Pin a future due date: the statute-driven resolver may produce one in
        // the past relative to the wall clock, which is what's under test here.
        $invoice->update(['due_date' => now()->addDays(10)]);

        return $invoice;
    }

    public function test_rejects_invoice_when_years_overlap_a_pending_invoice(): void
    {
        $property = $this->makeBillableProperty();
        $this->generateInvoice($property);

        $this->expectException(PropertyTaxPendingInvoiceOverlapException::class);

        $this->generateInvoice($property);
    }

    public function test_allows_invoice_when_previous_invoice_is_paid(): void
    {
        $property = $this->makeBillableProperty();
        $first = $this->generateInvoice($property);
        $first->update(['paid_at' => now()]);

        $second = $this->generateInvoice($property);

        $this->assertNotEquals($first->id, $second->id);
    }

    public function test_allows_invoice_when_previous_invoice_is_annulled(): void
    {
        $property = $this->makeBillableProperty();
        $first = $this->generateInvoice($property);
        $first->delete();

        $second = $this->generateInvoice($property);

        $this->assertNotEquals($first->id, $second->id);
    }

    public function test_allows_invoice_when_previous_invoice_is_expired(): void
    {
        $property = $this->makeBillableProperty();
        $first = $this->generateInvoice($property);
        $first->update(['due_date' => now()->subDay()]);

        $second = $this->generateInvoice($property);

        $this->assertNotEquals($first->id, $second->id);
    }

    public function test_rejects_invoice_when_previous_invoice_has_no_due_date(): void
    {
        $property = $this->makeBillableProperty();
        $first = $this->generateInvoice($property);
        $first->update(['due_date' => null]);

        $this->expectException(PropertyTaxPendingInvoiceOverlapException::class);

        $this->generateInvoice($property);
    }

    public function test_rejects_invoice_when_previous_invoice_is_due_today(): void
    {
        $property = $this->makeBillableProperty();
        $first = $this->generateInvoice($property);
        $first->update(['due_date' => today()]);

        $this->expectException(PropertyTaxPendingInvoiceOverlapException::class);

        $this->generateInvoice($property);
    }

    public function test_rejects_invoice_when_expired_previous_invoice_has_a_payment_in_progress(): void
    {
        $property = $this->makeBillableProperty();
        $first = $this->generateInvoice($property);
        $first->update(['due_date' => now()->subDay()]);
        ElectronicPayment::create([
            'status' => TransactionStatus::PROCESSING,
            'amount' => 100,
            'currency' => 'COP',
            'payable_id' => $first->id,
            'payable_type' => (new Invoice)->getMorphClass(),
        ]);

        $this->expectException(PropertyTaxPendingInvoiceOverlapException::class);

        $this->generateInvoice($property);
    }

    public function test_mass_generation_path_bypasses_the_overlap_check(): void
    {
        $property = $this->makeBillableProperty();
        $this->generateInvoice($property);

        $second = $this->generateInvoice($property, skip_check: true);

        $this->assertDatabaseHas('property_tax_invoices', ['id' => $second->id]);
    }

    public function test_annul_expired_invoices_command_soft_deletes_only_unpaid_past_due_invoices(): void
    {
        $property = $this->makeBillableProperty();

        $expired = $this->generateInvoice($property);
        $expired->update(['due_date' => now()->subDay()]);

        $paidExpired = $this->generateInvoice($property, skip_check: true);
        $paidExpired->update(['due_date' => now()->subDay(), 'paid_at' => now()]);

        $pending = $this->generateInvoice($property, skip_check: true);

        $this->artisan('treasury:annul-expired-invoices', ['--tenant' => $this->tenant->id])
            ->assertExitCode(0);

        tenancy()->initialize($this->tenant);

        $this->assertSoftDeleted('property_tax_invoices', ['id' => $expired->id]);
        $this->assertNull($paidExpired->fresh()->deleted_at);
        $this->assertNull($pending->fresh()->deleted_at);
    }

    public function test_rejects_invoice_when_years_overlap_a_pending_authorized_invoice(): void
    {
        $property = $this->makeBillableProperty();
        $authorized = AuthorizedInvoice::create([
            'property_id' => $property->id,
            'consecutive' => 40,
            'amount' => 1000,
            'years' => [now()->year],
            'due_date' => now()->addDays(10),
        ]);

        try {
            $this->generateInvoice($property);
            $this->fail('The pending authorized invoice should have blocked the new invoice.');
        } catch (PropertyTaxPendingInvoiceOverlapException $e) {
            $this->assertSame(['consecutive' => $authorized->consecutive], $e->params());
        }
    }

    public function test_allows_invoice_when_the_overlapping_authorized_invoice_expired(): void
    {
        $property = $this->makeBillableProperty();
        AuthorizedInvoice::create([
            'property_id' => $property->id,
            'consecutive' => 40,
            'amount' => 1000,
            'years' => [now()->year],
            'due_date' => now()->subDays(2),
        ]);

        $this->assertSame(41, $this->generateInvoice($property)->consecutive);
    }
}
