<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\Statute;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Illuminate\Support\Facades\Queue;
use Tests\Office\Feature\Concerns\DescribesPropertyOnGlobalLists;
use Tests\TenantTestCase;

class AgreementControllerTest extends TenantTestCase
{
    use DescribesPropertyOnGlobalLists;

    private OfficeUser $user;

    private Property $property;

    private AccountStatement $accountStatement;

    protected function setUp(): void
    {
        parent::setUp();

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();

        $this->user = OfficeUserFactory::new()->create();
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

    public function test_index_renders_with_agreements(): void
    {
        $agreement = Agreement::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'total_amount' => 1000,
            'years' => [2024],
            'agreed_at' => now(),
        ]);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.agreements.index', $this->property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/agreements/Index')
            ->has('agreements.data', 1)
            ->where('agreements.data.0.id', $agreement->id));
    }

    public function test_index_reports_payment_progress(): void
    {
        $agreement = Agreement::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'total_amount' => 1000,
            'years' => [2024],
            'agreed_at' => now(),
        ]);
        $agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 400]);
        $agreement->installments()->create(['number' => 2, 'due_date' => now()->addMonths(2), 'amount' => 600]);
        $first = $agreement->installments()->where('number', 1)->first();

        AgreementPayment::record($agreement, [$agreement->installments()->where('number', 2)->first()->id => 100], syncToFinanciero: false);
        AgreementPayment::record($agreement, [$first->id => 400], syncToFinanciero: false)->reverse();

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.agreements.index'))
            ->assertInertia(fn ($page) => $page
                ->where('agreements.data.0.installments_count', 2)
                ->where('agreements.data.0.paid_installments_count', 0)
                ->where('agreements.data.0.paid_amount', fn ($amount) => (float) $amount === 100.0));
    }

    public function test_index_filters_by_status_and_date(): void
    {
        $active = Agreement::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'total_amount' => 1000,
            'years' => [2024],
            'agreed_at' => '2026-01-10 10:00:00',
        ]);
        Agreement::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 2,
            'total_amount' => 1000,
            'years' => [2023],
            'agreed_at' => '2026-03-10 10:00:00',
            'annulled_at' => now(),
        ]);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.agreements.index', ['status' => 'active']))
            ->assertInertia(fn ($page) => $page
                ->has('agreements.data', 1)
                ->where('agreements.data.0.id', $active->id));

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.agreements.index', ['from' => '2026-02-01', 'to' => '2026-04-01']))
            ->assertInertia(fn ($page) => $page
                ->has('agreements.data', 1)
                ->where('agreements.data.0.consecutive', 2));
    }

    public function test_export_streams_a_spreadsheet_of_the_filtered_agreements(): void
    {
        Agreement::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'total_amount' => 1000,
            'years' => [2024],
            'agreed_at' => now(),
        ]);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.agreements.export', ['status' => 'active']));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('acuerdos-de-pago-', $response->headers->get('Content-Disposition'));
    }

    public function test_top_level_index_renders_across_properties(): void
    {
        $agreement = Agreement::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'total_amount' => 1000,
            'years' => [2024],
            'agreed_at' => now(),
        ]);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.agreements.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/agreements/Index')
            ->has('agreements.data', 1)
            ->where('agreements.data.0.id', $agreement->id)
            ->where('agreements.data.0.property.id', $this->property->id));
    }

    public function test_create_renders_with_account_statements(): void
    {
        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.agreements.create', $this->property));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/agreements/Create')
            ->has('accountStatements.data', 1)
            ->where('accountStatements.data.0.id', $this->accountStatement->id));
    }

    public function test_store_creates_agreement(): void
    {
        $response = $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.agreements.store', $this->property), [
                'account_statement_id' => $this->accountStatement->id,
                'installments' => [
                    ['due_date' => now()->addMonth()->toDateString(), 'amount' => 500],
                    ['due_date' => now()->addMonths(2)->toDateString(), 'amount' => 500],
                ],
            ]);

        $agreement = Agreement::firstOrFail();
        $response->assertRedirect(route('office.treasury.properties.agreements.show', [$this->property, $agreement]));

        $this->assertSame($this->property->id, $agreement->property_id);
        $this->assertSame($this->accountStatement->id, $agreement->account_statement_id);
        $this->assertSame(1, $agreement->consecutive);
        $this->assertCount(2, $agreement->installments);
    }

    public function test_store_shows_error_when_installments_do_not_sum_to_total(): void
    {
        $response = $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.agreements.store', $this->property), [
                'account_statement_id' => $this->accountStatement->id,
                'installments' => [
                    ['due_date' => now()->addMonth()->toDateString(), 'amount' => 500],
                ],
            ]);

        $response->assertSessionHas('office.error');
        $this->assertSame(0, Agreement::count());
    }

    public function test_store_is_blocked_when_a_live_agreement_covers_the_same_year(): void
    {
        Agreement::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'total_amount' => 1000,
            'years' => [2024],
            'agreed_at' => now(),
        ]);

        $response = $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.agreements.store', $this->property), [
                'account_statement_id' => $this->accountStatement->id,
                'installments' => [
                    ['due_date' => now()->addMonth()->toDateString(), 'amount' => 1000],
                ],
            ]);

        $response->assertSessionHas('office.error');
        $this->assertSame(1, Agreement::count());
    }

    public function test_store_is_allowed_again_once_the_previous_agreement_is_annulled(): void
    {
        Agreement::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'total_amount' => 1000,
            'years' => [2024],
            'agreed_at' => now(),
            'annulled_at' => now(),
        ]);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.agreements.store', $this->property), [
                'account_statement_id' => $this->accountStatement->id,
                'installments' => [
                    ['due_date' => now()->addMonth()->toDateString(), 'amount' => 1000],
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Agreement::count());
    }

    public function test_show_renders_with_agreement(): void
    {
        $agreement = Agreement::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'total_amount' => 1000,
            'years' => [2024],
            'agreed_at' => now(),
        ]);
        $agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 1000]);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.agreements.show', [$this->property, $agreement]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/properties/agreements/Show')
            ->where('agreement.id', $agreement->id)
            ->has('agreement.installments', 1));
    }

    public function test_show_passes_the_ledger_progress_and_each_abono_posting(): void
    {
        $agreement = Agreement::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'total_amount' => 1000,
            'years' => [2024],
            'agreed_at' => now(),
        ]);
        $installment = $agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 1000]);
        $payment = AgreementPayment::record($agreement, [$installment->id => 400], syncToFinanciero: false);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.agreements.show', [$this->property, $agreement]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('progress')
                ->where('postings.'.$payment->id.'.status', 'external')
                ->where('postings.'.$payment->id.'.retryable', false)
                ->where('postings.'.$payment->id.'.voucher_number', null));
    }

    /** Financiero had the abono's number taken. The number stays in view while the reversal is on its way. */
    public function test_show_gives_the_number_the_voucher_of_an_abono_took_in_financiero(): void
    {
        $agreement = Agreement::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'total_amount' => 1000,
            'years' => [2024],
            'agreed_at' => now(),
        ]);
        $installment = $agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 1000]);
        Queue::fake();
        $payment = AgreementPayment::record($agreement, [$installment->id => 400]);
        FinancieroPosting::sole()->update(['status' => FinancieroPostingStatus::POSTED, 'attempts' => 1, 'may_be_booked' => true, 'financiero_reference' => ['tipo_comp' => 34, 'numerotipo' => 13, 'id_recibos' => []]]);
        $shows = fn (string $operation) => $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.agreements.show', [$this->property, $agreement]))
            ->assertInertia(fn ($page) => $page
                ->where("postings.{$payment->id}.operation", $operation)
                ->where("postings.{$payment->id}.voucher_number", 13));

        $shows(FinancieroPostingOperation::VOUCHER->label());
        $payment->reverse();
        $shows(FinancieroPostingOperation::VOUCHER_REVERSAL->label());
    }

    public function test_annul_marks_agreement_annulled(): void
    {
        $agreement = Agreement::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'total_amount' => 1000,
            'years' => [2024],
            'agreed_at' => now(),
        ]);
        $agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 1000]);

        $response = $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.properties.agreements.annul', [$this->property, $agreement]));

        $response->assertRedirect();
        $this->assertNotNull($agreement->fresh()->annulled_at);
    }

    public function test_download_streams_pdf(): void
    {
        $agreement = Agreement::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'total_amount' => 1000,
            'years' => [2024],
            'agreed_at' => now(),
        ]);
        $agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 1000]);

        $response = $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.agreements.download', [$this->property, $agreement]));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
    }

    public function test_download_installment_streams_pdf_and_rejects_foreign_installments(): void
    {
        $agreement = Agreement::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 1,
            'total_amount' => 1000,
            'years' => [2024],
            'agreed_at' => now(),
        ]);
        $installment = $agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 1000]);

        $other = Agreement::create([
            'property_id' => $this->property->id,
            'account_statement_id' => $this->accountStatement->id,
            'consecutive' => 2,
            'total_amount' => 500,
            'years' => [2023],
            'agreed_at' => now(),
        ]);
        $foreign = $other->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 500]);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.agreements.installments.download', [$this->property, $agreement, $installment]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.properties.agreements.installments.download', [$this->property, $agreement, $foreign]))
            ->assertNotFound();
    }

    public function test_global_index_describes_each_agreement_property_like_the_invoices_list(): void
    {
        $property = $this->makeDescribedProperty();
        Agreement::create([
            'property_id' => $property->id,
            'consecutive' => 2,
            'total_amount' => 1000,
            'years' => [2026],
            'agreed_at' => now(),
        ]);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.agreements.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $this->assertDescribesProperty(
                $page->component('treasury/agreements/Index')->has('agreements.data', 1),
                'agreements.data.0.property',
            ));
    }
}
