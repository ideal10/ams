<?php

namespace Tests\Office\Feature\Api\Financiero;

use App\Models\FinancieroServicePrincipal;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\FinancieroServicePrincipalFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Database\Factories\Office\Models\Treasury\PropertyTax\StatuteFactory;
use Laravel\Sanctum\Sanctum;
use Tests\TenantTestCase;

class AgreementControllerTest extends TenantTestCase
{
    private FinancieroServicePrincipal $principal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->principal = FinancieroServicePrincipalFactory::new()->create([
            'tenant_id' => $this->tenant->id,
        ]);
    }

    private function makeAccountStatementWithAssessments(float|string $total = 1000): AccountStatement
    {
        $property = PropertyFactory::new()->create();
        $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => 2024]);
        $statute = StatuteFactory::new()->create();

        $assessment = Assessment::forceCreate([
            'fiscal_year' => 2024,
            'total_value' => $total,
            'total' => $total,
            'record_id' => $record->id,
            'statute_id' => $statute->id,
        ]);

        AssessmentDetail::forceCreate(['type' => 'property', 'value' => $total, 'net_value' => $total, 'total' => $total, 'assessment_id' => $assessment->id]);

        $accountStatement = AccountStatement::create([
            'property_id' => $property->id,
            'consecutive' => 1,
            'years' => [2024],
            'valid_before' => now()->addDays(30),
        ]);
        $accountStatement->assessments()->attach($assessment);

        return $accountStatement;
    }

    public function test_store_creates_agreement_with_installments_summing_to_account_statement_total(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:write'], 'financiero_service');

        $accountStatement = $this->makeAccountStatementWithAssessments(1000);

        $response = $this->postJson(route('office.api.financiero.property-tax.agreements.store'), [
            'account_statement_consecutive' => $accountStatement->consecutive,
            'installments' => [
                ['due_date' => now()->addMonth()->toDateString(), 'amount' => 500],
                ['due_date' => now()->addMonths(2)->toDateString(), 'amount' => 500],
            ],
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('property_tax_agreements', [
            'account_statement_id' => $accountStatement->id,
            'total_amount' => 1000,
        ]);
        $this->assertSame(2, Agreement::first()->installments()->count());
    }

    public function test_a_financiero_from_before_the_contract_may_send_cents_and_the_last_installment_takes_the_difference(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:write'], 'financiero_service');
        $accountStatement = $this->makeAccountStatementWithAssessments('1000.50');

        $this->postJson(route('office.api.financiero.property-tax.agreements.store'), [
            'account_statement_consecutive' => $accountStatement->consecutive,
            'installments' => [
                ['due_date' => now()->addMonth()->toDateString(), 'amount' => 500.25],
                ['due_date' => now()->addMonths(2)->toDateString(), 'amount' => 500.25],
            ],
        ])->assertCreated();

        $agreement = Agreement::sole();
        $this->assertSame('1001.00', MoneyFactory::toDecimalString($agreement->total_amount));
        $this->assertSame(['1001'], array_column($agreement->year_amounts, 'total'));
        $this->assertSame(['501.00', '500.00'], $agreement->installments()->orderBy('number')->get()->map(fn ($installment) => MoneyFactory::toDecimalString($installment->amount))->all());

        $this->postJson(route('office.api.financiero.property-tax.agreement-payments.store'), [
            'agreement_consecutive' => $agreement->consecutive,
            'installments' => [['number' => 1, 'amount' => 500.25]],
        ])->assertCreated();

        $this->assertSame('501.00', MoneyFactory::toDecimalString($agreement->activePaidAmount()));
        $this->assertNotNull($agreement->installments()->where('number', 1)->value('paid_at'));
    }

    /**
     * 2023 owes 137.04 and 2024 136.96: the statement gives the four pesos its
     * cents make up to 2023, so an agreement of 2023 alone owes 139.
     */
    public function test_a_financiero_from_before_the_contract_may_send_the_cents_of_some_of_the_statement_years(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:write'], 'financiero_service');
        $accountStatement = $this->makeAccountStatementWithAssessments();
        $first = $accountStatement->assessments()->sole();

        foreach ([2023 => '51', 2024 => '49'] as $year => $cents) {
            $record = PropertyRecordFactory::new()->create(['property_id' => $accountStatement->property_id, 'fiscal_year' => $year]);
            $assessment = Assessment::forceCreate(['fiscal_year' => $year, 'total_value' => 0, 'total' => $year === 2023 ? '137.04' : '136.96', 'record_id' => $record->id, 'statute_id' => $first->statute_id]);

            foreach (['property' => [100, 10], 'fire_department' => [20, 5]] as $type => [$net, $interest]) {
                AssessmentDetail::forceCreate(['type' => $type, 'value' => "{$net}.{$cents}", 'net_value' => "{$net}.{$cents}", 'interest' => "{$interest}.{$cents}", 'total' => $net + $interest + 2 * (int) $cents / 100, 'assessment_id' => $assessment->id]);
            }

            $assessments[$year] = $assessment->id;
        }

        $accountStatement->assessments()->sync($assessments);
        $store = fn (float $amount) => $this->postJson(route('office.api.financiero.property-tax.agreements.store'), [
            'account_statement_consecutive' => $accountStatement->consecutive,
            'assessment_ids' => [$assessments[2023]],
            'installments' => [['due_date' => now()->addMonth()->toDateString(), 'amount' => $amount]],
        ]);

        $store(120.04)->assertUnprocessable();
        $store(137.04)->assertCreated();

        $agreement = Agreement::sole();
        $this->assertSame('139.00', MoneyFactory::toDecimalString($agreement->total_amount));
        $this->assertSame('139.00', MoneyFactory::toDecimalString($agreement->installments()->sole()->amount));
    }

    public function test_one_that_speaks_the_contract_sends_whole_pesos(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:write'], 'financiero_service');
        $accountStatement = $this->makeAccountStatementWithAssessments('1000.50');
        $store = fn (int|float ...$amounts) => $this->postJson(route('office.api.financiero.property-tax.agreements.store'), [
            'account_statement_consecutive' => $accountStatement->consecutive,
            'installments' => array_map(fn (int|float $amount): array => ['due_date' => now()->addMonth()->toDateString(), 'amount' => $amount], $amounts),
        ], ['X-Bridge-Contract' => '1']);

        $store(500.25, 500.25)->assertJsonValidationErrors(['installments.0.amount', 'installments.1.amount']);
        $store(500, 500)->assertUnprocessable();
        $store(500, 501)->assertCreated();

        $this->postJson(route('office.api.financiero.property-tax.agreement-payments.store'), [
            'agreement_consecutive' => Agreement::sole()->consecutive,
            'installments' => [['number' => 1, 'amount' => '499.50']],
        ], ['X-Bridge-Contract' => '1', 'Idempotency-Key' => 'fin:agreement-payment:61:0'])->assertJsonValidationErrors('installments.0.amount');
    }

    public function test_store_rejects_installments_that_do_not_sum_to_the_total(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:write'], 'financiero_service');

        $accountStatement = $this->makeAccountStatementWithAssessments(1000);

        $response = $this->postJson(route('office.api.financiero.property-tax.agreements.store'), [
            'account_statement_consecutive' => $accountStatement->consecutive,
            'installments' => [
                ['due_date' => now()->addMonth()->toDateString(), 'amount' => 500],
            ],
        ]);

        $response->assertUnprocessable();
    }

    public function test_store_rejects_a_second_live_agreement_for_the_same_year(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:write'], 'financiero_service');

        $accountStatement = $this->makeAccountStatementWithAssessments(1000);
        $payload = [
            'account_statement_consecutive' => $accountStatement->consecutive,
            'installments' => [
                ['due_date' => now()->addMonth()->toDateString(), 'amount' => 1000],
            ],
        ];

        $this->postJson(route('office.api.financiero.property-tax.agreements.store'), $payload)->assertCreated();
        $this->postJson(route('office.api.financiero.property-tax.agreements.store'), $payload)->assertUnprocessable();

        $this->assertSame(1, Agreement::count());

        Agreement::first()->annul();

        $this->postJson(route('office.api.financiero.property-tax.agreements.store'), $payload)->assertCreated();
    }

    public function test_recording_payments_for_all_installments_marks_the_agreement_paid(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:write'], 'financiero_service');

        $accountStatement = $this->makeAccountStatementWithAssessments(1000);

        $this->postJson(route('office.api.financiero.property-tax.agreements.store'), [
            'account_statement_consecutive' => $accountStatement->consecutive,
            'installments' => [
                ['due_date' => now()->addMonth()->toDateString(), 'amount' => 500],
                ['due_date' => now()->addMonths(2)->toDateString(), 'amount' => 500],
            ],
        ]);

        $agreement = Agreement::first();

        $firstResponse = $this->postJson(route('office.api.financiero.property-tax.agreement-payments.store'), [
            'agreement_consecutive' => $agreement->consecutive,
            'installments' => [['number' => 1, 'amount' => 500]],
        ]);
        $firstResponse->assertCreated();

        $agreement->refresh();
        $this->assertNull($agreement->paid_at);

        $secondResponse = $this->postJson(route('office.api.financiero.property-tax.agreement-payments.store'), [
            'agreement_consecutive' => $agreement->consecutive,
            'installments' => [['number' => 2, 'amount' => 500]],
        ]);
        $secondResponse->assertCreated();

        $agreement->refresh();
        $this->assertNotNull($agreement->paid_at);
    }

    public function test_reversing_a_payment_unmarks_the_installment_and_agreement(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:write'], 'financiero_service');

        $accountStatement = $this->makeAccountStatementWithAssessments(500);

        $this->postJson(route('office.api.financiero.property-tax.agreements.store'), [
            'account_statement_consecutive' => $accountStatement->consecutive,
            'installments' => [
                ['due_date' => now()->addMonth()->toDateString(), 'amount' => 500],
            ],
        ]);

        $agreement = Agreement::first();

        $this->postJson(route('office.api.financiero.property-tax.agreement-payments.store'), [
            'agreement_consecutive' => $agreement->consecutive,
            'installments' => [['number' => 1, 'amount' => 500]],
        ])->assertCreated();

        $agreement->refresh();
        $this->assertNotNull($agreement->paid_at);

        $payment = AgreementPayment::first();

        $this->deleteJson(route('office.api.financiero.property-tax.agreement-payments.destroy', [
            'consecutive' => $payment->consecutive,
        ]))->assertOk();

        $agreement->refresh();
        $this->assertNull($agreement->paid_at);
        $this->assertNull($agreement->installments()->first()->paid_at);
    }

    public function test_annul_reverses_any_payments_and_marks_agreement_annulled(): void
    {
        Sanctum::actingAs($this->principal, ['property-tax:write'], 'financiero_service');

        $accountStatement = $this->makeAccountStatementWithAssessments(500);

        $this->postJson(route('office.api.financiero.property-tax.agreements.store'), [
            'account_statement_consecutive' => $accountStatement->consecutive,
            'installments' => [
                ['due_date' => now()->addMonth()->toDateString(), 'amount' => 500],
            ],
        ]);

        $agreement = Agreement::first();

        $this->postJson(route('office.api.financiero.property-tax.agreement-payments.store'), [
            'agreement_consecutive' => $agreement->consecutive,
            'installments' => [['number' => 1, 'amount' => 500]],
        ])->assertCreated();

        $response = $this->postJson(route('office.api.financiero.property-tax.agreements.annul', [
            'consecutive' => $agreement->consecutive,
        ]));
        $response->assertOk();

        $agreement->refresh();
        $this->assertNotNull($agreement->annulled_at);
        $this->assertNull($agreement->paid_at);
        $this->assertNotNull(AgreementPayment::first()->reversed_at);
    }
}
