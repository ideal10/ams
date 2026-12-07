<?php

namespace Tests\Private\Feature;

use App\Private\Jobs\Treasury\SyncPropertyTaxLiquidation;
use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyRecordFactory;
use Illuminate\Support\Facades\Queue;
use Tests\TenantTestCase;

class AuthorizedInvoiceControllerTest extends TenantTestCase
{
    private PrivateUser $user;

    private Property $property;

    private AccountStatement $accountStatement;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
        $this->property = PropertyFactory::new()->create();

        $record = PropertyRecordFactory::new()->for($this->property)->create(['fiscal_year' => 2024]);
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2024]);
        $concept = Concept::create([
            'type' => 'property',
            'has_incentive_discount' => false,
            'has_interest' => false,
            'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
        $conceptRate = $concept->rates()->create(['value' => 10, 'divisor' => 1000]);

        $assessment = Assessment::forceCreate([
            'fiscal_year' => 2024,
            'total_value' => 1000,
            'total' => 1000,
            'record_id' => $record->id,
            'statute_id' => $statute->id,
        ]);

        AssessmentDetail::forceCreate([
            'type' => 'property',
            'value' => 1000,
            'net_value' => 1000,
            'total' => 1000,
            'concept_rate_id' => $conceptRate->id,
            'assessment_id' => $assessment->id,
        ]);

        $this->accountStatement = AccountStatement::create([
            'property_id' => $this->property->id,
            'consecutive' => 1,
            'years' => [2024],
            'valid_before' => now()->addDays(30),
        ]);
        $this->accountStatement->assessments()->attach($assessment);
    }

    public function test_index_renders_with_authorized_invoices(): void
    {
        $invoice = AuthorizedInvoice::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addDays(30),
        ]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.authorized_invoices.index', $this->property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/authorized-invoices/Index')
            ->has('authorizedInvoices.data', 1)
            ->where('authorizedInvoices.data.0.id', $invoice->id));
    }

    public function test_top_level_index_renders_across_properties(): void
    {
        $invoice = AuthorizedInvoice::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addDays(30),
        ]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.authorized_invoices.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/authorized-invoices/Index')
            ->has('authorizedInvoices.data', 1)
            ->where('authorizedInvoices.data.0.id', $invoice->id)
            ->where('authorizedInvoices.data.0.property.id', $this->property->id));
    }

    public function test_create_renders_with_account_statements(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.authorized_invoices.create', $this->property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/authorized-invoices/Create')
            ->has('accountStatements.data', 1));
    }

    public function test_store_creates_authorized_invoice(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.authorized_invoices.store', $this->property), [
                'account_statement_id' => $this->accountStatement->id,
            ]);

        $invoice = AuthorizedInvoice::firstOrFail();
        $response->assertRedirect(route('private.treasury.properties.authorized_invoices.show', [$this->property, $invoice]));

        $this->assertSame($this->property->id, $invoice->property_id);
        $this->assertSame($this->accountStatement->id, $invoice->account_statement_id);
        $this->assertSame(1, $invoice->consecutive);
    }

    public function test_show_renders_with_authorized_invoice(): void
    {
        $invoice = AuthorizedInvoice::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addDays(30),
        ]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.authorized_invoices.show', [$this->property, $invoice]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/authorized-invoices/Show')
            ->where('authorizedInvoice.id', $invoice->id));
    }

    public function test_trashed_toggle_soft_deletes_and_restores(): void
    {
        $invoice = AuthorizedInvoice::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addDays(30),
        ]);

        $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.properties.authorized_invoices.trashed_toggle', [$this->property, $invoice]))
            ->assertRedirect();
        $this->assertNotNull($invoice->fresh()->deleted_at);

        $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.properties.authorized_invoices.trashed_toggle', [$this->property, $invoice]))
            ->assertRedirect();
        $this->assertNull($invoice->fresh()->deleted_at);
    }

    public function test_download_streams_pdf(): void
    {
        $invoice = AuthorizedInvoice::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addDays(30),
        ]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.authorized_invoices.download', [$this->property, $invoice]));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
    }

    public function test_store_queues_the_financiero_liquidation_mirror(): void
    {
        Queue::fake();

        $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.authorized_invoices.store', $this->property), [
                'account_statement_id' => $this->accountStatement->id,
            ]);

        Queue::assertPushed(SyncPropertyTaxLiquidation::class, fn ($job) => $job->invoiceConsecutive === AuthorizedInvoice::firstOrFail()->consecutive);
    }

    public function test_store_is_refused_while_a_pending_invoice_carries_the_years(): void
    {
        Invoice::create([
            'property_id' => $this->property->id,
            'consecutive' => 5,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addDays(10),
        ]);

        $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.authorized_invoices.store', $this->property), [
                'account_statement_id' => $this->accountStatement->id,
            ])
            ->assertSessionHasErrors(['error' => __('exceptions.private.treasury.property_tax.pending_invoice_overlap', ['consecutive' => 5])]);

        $this->assertSame(0, AuthorizedInvoice::count());
    }

    public function test_store_is_refused_while_a_pending_authorized_invoice_carries_the_years(): void
    {
        $this->authorizedInvoice();

        $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.authorized_invoices.store', $this->property), [
                'account_statement_id' => $this->accountStatement->id,
            ])
            ->assertSessionHasErrors('error');

        $this->assertSame(1, AuthorizedInvoice::count());
    }

    public function test_store_is_allowed_once_the_overlapping_invoice_expired(): void
    {
        Invoice::create([
            'property_id' => $this->property->id,
            'consecutive' => 5,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->subDays(2),
        ]);

        $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.authorized_invoices.store', $this->property), [
                'account_statement_id' => $this->accountStatement->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(6, AuthorizedInvoice::firstOrFail()->consecutive);
    }

    public function test_annulling_and_restoring_queue_the_financiero_liquidation_mirror(): void
    {
        Queue::fake();
        $invoice = $this->authorizedInvoice();

        $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.properties.authorized_invoices.trashed_toggle', [$this->property, $invoice]));
        $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.properties.authorized_invoices.trashed_toggle', [$this->property, $invoice]));

        Queue::assertPushed(SyncPropertyTaxLiquidation::class, 2);
    }

    public function test_a_paid_authorized_invoice_cannot_be_annulled(): void
    {
        $invoice = $this->authorizedInvoice();
        $invoice->forceFill(['paid_at' => now()])->save();

        $this->actingAs($this->user, 'private')
            ->patch(route('private.treasury.properties.authorized_invoices.trashed_toggle', [$this->property, $invoice]))
            ->assertSessionHasErrors('error');

        $this->assertNull($invoice->fresh()->deleted_at);
    }

    private function authorizedInvoice(): AuthorizedInvoice
    {
        return AuthorizedInvoice::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'amount' => 1000,
            'years' => [2024],
            'due_date' => now()->addDays(30),
        ]);
    }
}
