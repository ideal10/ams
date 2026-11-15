<?php

namespace Tests\Private\Feature\Api\Financiero;

use App\Private\Models\Treasury\PropertyTax\Agreement;
use App\Private\Models\Treasury\PropertyTax\AgreementPayment;
use Tests\Private\Feature\Api\Financiero\Concerns\MakesFinancieroFixtures;
use Tests\TenantTestCase;

class AgreementPaymentReadControllerTest extends TenantTestCase
{
    use MakesFinancieroFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPrincipal();
    }

    public function test_lookup_returns_the_payment_its_agreement_progress_and_the_years_it_settled(): void
    {
        $this->actAsFinanciero(['property-tax:read']);
        $this->paymentOn('2026-05-10', consecutive: 254);

        $this->postJson(route('private.api.financiero.property-tax.agreement-payments.lookup'), ['consecutives' => [254, 300]])
            ->assertOk()
            ->assertJsonPath('data.0.consecutive', 254)
            ->assertJsonPath('data.0.agreement_consecutive', 53)
            ->assertJsonPath('data.0.agreement_installments', 2)
            ->assertJsonPath('data.0.agreement_paid_installments', 1)
            ->assertJsonPath('data.0.cadastral_code', '01-02-03')
            ->assertJsonPath('data.0.payer.identification_number', '900123')
            ->assertJsonPath('data.0.amount', '800')
            ->assertJsonPath('data.0.payment_method', 'bank')
            ->assertJsonPath('data.0.settled_years.0.fiscal_year', 2023)
            ->assertJsonPath('data.0.settled_years.0.property', '800')
            ->assertJsonPath('missing', [300]);
    }

    public function test_index_lists_the_payments_made_between_two_dates(): void
    {
        $this->actAsFinanciero(['property-tax:read']);
        $this->paymentOn('2026-05-10', consecutive: 254);

        $this->getJson(route('private.api.financiero.property-tax.agreement-payments.index', ['paid_from' => '2026-05-10', 'paid_to' => '2026-05-10']))
            ->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(route('private.api.financiero.property-tax.agreement-payments.index', ['paid_from' => '2026-05-11', 'paid_to' => '2026-05-12']))
            ->assertOk()->assertJsonCount(0, 'data');
    }

    /**
     * Agreement 53 over the billed invoice's two years, two installments,
     * the first one paid by payment `consecutive`, which settled 2023.
     */
    private function paymentOn(string $paidOn, int $consecutive): AgreementPayment
    {
        $invoice = $this->makeBilledInvoice();
        $agreement = Agreement::create([
            'property_id' => $invoice->property_id,
            'consecutive' => 53,
            'total_amount' => 1310,
            'years' => [2023, 2024],
            'agreed_at' => '2026-05-01',
        ]);
        $agreement->assessments()->attach($invoice->assessments->pluck('id'));
        $agreement->installments()->createMany([
            ['number' => 1, 'due_date' => '2026-05-15', 'amount' => 800, 'paid_at' => $paidOn],
            ['number' => 2, 'due_date' => '2026-06-15', 'amount' => 510],
        ]);

        return AgreementPayment::forceCreate([
            'agreement_id' => $agreement->id,
            'consecutive' => $consecutive,
            'amount' => 800,
            'payment_method' => 'bank',
            'bank_account' => '111005001',
            'paid_on' => $paidOn,
            'concept' => 'Abono 1',
            'settled_years' => [2023],
        ]);
    }
}
