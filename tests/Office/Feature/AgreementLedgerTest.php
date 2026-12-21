<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Services\Treasury\Ledger\AgreementLedger;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Database\Factories\Office\Models\Treasury\PropertyOwnerFactory;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Illuminate\Support\Facades\Http;
use Money\Money;
use Tests\TenantTestCase;

class AgreementLedgerTest extends TenantTestCase
{
    private Agreement $agreement;

    protected function setUp(): void
    {
        parent::setUp();

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();

        $this->actingAs(OfficeUserFactory::new()->create(['identification_number' => '1010']), 'office');

        $property = PropertyFactory::new()->create(['cadastral_code' => '01-02-03']);
        PropertyOwnerFactory::new()->create(['property_id' => $property->id, 'fiscal_year' => 2024, 'is_main' => true, 'identification_number' => '900100']);
        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2023]);

        $this->agreement = Agreement::create([
            'property_id' => $property->id,
            'consecutive' => 7,
            'total_amount' => 1500,
            'years' => [2023, 2024],
            'agreed_at' => now(),
        ]);

        // 2023: 400 property + 100 net interest; 2024: 1000 property.
        foreach ([2023 => [400, 150, 50], 2024 => [1000, 0, 0]] as $year => [$net, $interest, $discount]) {
            $record = PropertyRecordFactory::new()->for($property)->create(['fiscal_year' => $year]);
            $total = $net + $interest - $discount;
            $assessment = Assessment::forceCreate([
                'fiscal_year' => $year, 'total_value' => $net, 'total' => $total, 'record_id' => $record->id, 'statute_id' => $statute->id,
            ]);
            AssessmentDetail::forceCreate([
                'type' => 'property', 'value' => $net, 'net_value' => $net, 'interest' => $interest, 'interest_discount' => $discount, 'total' => $total, 'assessment_id' => $assessment->id,
            ]);
            $this->agreement->assessments()->attach($assessment);
        }

        $this->agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 600]);
        $this->agreement->installments()->create(['number' => 2, 'due_date' => now()->addMonths(2), 'amount' => 900]);
    }

    public function test_abonos_are_split_per_year_and_concept_interest_first(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'id_recibos' => [1]])]);
        $installments = $this->agreement->installments()->orderBy('number')->get();

        AgreementPayment::record($this->agreement, [$installments[0]->id => 300]);
        AgreementPayment::record($this->agreement, [$installments[0]->id => 300]);

        $this->assertSame([
            ['2023', 'property_interest', '100.00', '100.00', '0.00'],
            ['2023', 'property', '400.00', '400.00', '0.00'],
            ['2024', 'property', '1000.00', '100.00', '900.00'],
        ], $this->progress());

        $account = TaxpayerAccount::sole();
        $this->assertSame('900100', $account->taxpayer_identification);
        $this->assertSame('900.00', MoneyFactory::toDecimalString($account->balance()));
    }

    public function test_the_financiero_voucher_books_the_settled_years(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'id_recibos' => [1]])]);
        $installments = $this->agreement->installments()->orderBy('number')->get();

        $payment = AgreementPayment::record($this->agreement, [$installments[0]->id => 600]);

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/agreement-payment-voucher')
            && $request['payment_consecutive'] === $payment->consecutive
            && $request['amount'] === '600'
            && count($request['settled_assessments']) === 1
            && (int) $request['settled_assessments'][0]['fiscal_year'] === 2023);
        $this->assertSame([2023], $payment->settled_years);
        $posting = FinancieroPosting::sole();
        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->status);
        $this->assertNotNull($posting->transaction_id);
    }

    public function test_a_reversed_abono_gives_its_concepts_back(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'id_recibos' => [1]])]);
        $installments = $this->agreement->installments()->orderBy('number')->get();

        AgreementPayment::record($this->agreement, [$installments[0]->id => 300]);
        AgreementPayment::record($this->agreement, [$installments[0]->id => 300])->reverse();

        $this->assertSame([
            ['2023', 'property_interest', '100.00', '100.00', '0.00'],
            ['2023', 'property', '400.00', '200.00', '200.00'],
            ['2024', 'property', '1000.00', '0.00', '1000.00'],
        ], $this->progress());
        $this->assertSame(1, FinancieroPosting::where('operation', FinancieroPostingOperation::VOUCHER_REVERSAL)->count());
    }

    public function test_payments_from_financiero_are_recorded_as_already_booked(): void
    {
        Http::fake();
        $installments = $this->agreement->installments()->orderBy('number')->get();

        AgreementPayment::record($this->agreement, [$installments[0]->id => 600], syncToFinanciero: false);

        Http::assertNothingSent();
        $this->assertSame(FinancieroPostingStatus::EXTERNAL, FinancieroPosting::sole()->status);
        $this->assertSame('0.00', MoneyFactory::toDecimalString($this->progress2023Outstanding()));
    }

    public function test_annulling_the_agreement_clears_its_debt(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'id_recibos' => [1]])]);
        $installments = $this->agreement->installments()->orderBy('number')->get();
        AgreementPayment::record($this->agreement, [$installments[0]->id => 600]);

        $this->agreement->annul();

        $this->assertSame([], app(AgreementLedger::class)->outstanding($this->agreement));
        $this->assertSame('0.00', MoneyFactory::toDecimalString(TaxpayerAccount::sole()->balance()));
    }

    /**
     * @return list<array{string, string, string, string, string}>
     */
    private function progress(): array
    {
        return array_map(fn (array $row): array => [
            (string) $row['fiscal_year'],
            $row['concept']->value,
            MoneyFactory::toDecimalString($row['charged']),
            MoneyFactory::toDecimalString($row['paid']),
            MoneyFactory::toDecimalString($row['outstanding']),
        ], app(AgreementLedger::class)->progress($this->agreement->fresh()));
    }

    private function progress2023Outstanding(): Money
    {
        return collect(app(AgreementLedger::class)->progress($this->agreement->fresh()))
            ->where('fiscal_year', 2023)
            ->reduce(fn ($carry, array $row) => $carry->add($row['outstanding']), MoneyFactory::zero());
    }
}
