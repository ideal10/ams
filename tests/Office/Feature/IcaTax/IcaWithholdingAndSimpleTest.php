<?php

namespace Tests\Office\Feature\IcaTax;

use App\Office\Calculators\Treasury\IcaTax\DeclarationInput;
use App\Office\Calculators\Treasury\IcaTax\WithholdingInput;
use App\Office\Enums\Treasury\IcaTax\ActivityType;
use App\Office\Enums\Treasury\IcaTax\CalculationMode;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Exceptions\Treasury\IcaTax\IcaTaxRefused;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\SimpleRegimeTransfer;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Models\Treasury\IcaTax\WithholdingDetail;
use App\Office\Services\Treasury\IcaTax\IcaFilingService;
use App\Office\Services\Treasury\IcaTax\IcaPrefill;
use App\Office\Services\Treasury\IcaTax\PaymentSlipService;
use App\Office\Services\Treasury\IcaTax\SimpleRegimeTransfers;
use App\Office\Services\Treasury\Ledger\ImputationAllocator;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Closure;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Parties\PartyFactory;
use Database\Factories\Office\Models\Treasury\IcaTax\TaxpayerFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Office\Feature\Concerns\MakesIcaTaxSetup;
use Tests\TenantTestCase;

/**
 * Workflow F: withholding agents file ReteICA returns, self-withholders file
 * self-withholding returns, both charged and booked like the annual return;
 * the annual return is prefilled from them and from last year's return; and
 * SIMPLE regime ICA is recorded as DIAN transfers, never filed.
 */
class IcaWithholdingAndSimpleTest extends TenantTestCase
{
    use MakesIcaTaxSetup;

    private string $userId;

    private Taxpayer $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures();
        $this->travelTo('2025-03-01 10:00:00');
        $this->financieroBooksIca();

        $this->userId = OfficeUserFactory::new()->create(['identification_number' => '1010'])->id;
        $this->setUpIcaTax();
        $this->agent = TaxpayerFactory::new()->create([
            'party_id' => PartyFactory::new()->legal()->create(['identification_number' => '800555666'])->id,
            'is_withholding_agent' => true,
        ]);
    }

    public function test_a_withholding_agent_files_a_return_that_is_charged_and_booked_under_p11(): void
    {
        $service = app(IcaFilingService::class);
        $draft = $service->draft($this->agent, FormType::WITHHOLDING, 2024, 6, ActivityType::COMMERCIAL, $this->withholdingInput());

        $this->assertSame(['900123456', '1020304'], $draft->withholdingDetails()->orderBy('id')->pluck('identification')->all());
        $this->assertSame($this->taxpayer->party_id, WithholdingDetail::query()->where('identification', '900123456')->value('party_id'));
        $this->assertCount(count(FormType::WITHHOLDING->lines()), $draft->lines);

        $filed = $service->file($draft, $this->userId);

        $this->assertSame('120000.00', MoneyFactory::toDecimalString($filed->lineAmount(FormLine::TOTAL_TAX)));
        $this->assertSame('120000.00', MoneyFactory::toDecimalString(ImputationAllocator::total(app(PaymentSlipService::class)->outstanding($filed))));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/ica-tax-posting')
            && $request['operation'] === 'accrual'
            && $request['tercero'] === '800555666'
            && collect($request['lines'])->pluck('amount', 'code')->all() === ['P11' => '120000.00']);
    }

    public function test_only_agents_file_withholdings_only_self_withholders_self_withholdings_and_nobody_simple(): void
    {
        $service = app(IcaFilingService::class);

        $this->assertRefused('exceptions.office.ica_tax.not_withholding_agent', fn () => $service->draft($this->taxpayer, FormType::WITHHOLDING, 2024, 1, ActivityType::COMMERCIAL, $this->withholdingInput()));
        $this->assertRefused('exceptions.office.ica_tax.not_self_withholder', fn () => $service->draft($this->taxpayer, FormType::SELF_WITHHOLDING, 2024, 1, ActivityType::COMMERCIAL, $this->withholdingInput()));
        $this->assertRefused('exceptions.office.ica_tax.simple_through_dian', fn () => $service->draft($this->taxpayer, FormType::SIMPLE, 2024, 1, ActivityType::COMMERCIAL, $this->icaInput()));
        $this->assertSame(0, Declaration::query()->count());
    }

    public function test_the_annual_return_is_prefilled_from_withholdings_self_withholdings_and_last_year(): void
    {
        $service = app(IcaFilingService::class);
        $service->file($service->draft($this->agent, FormType::WITHHOLDING, 2024, 6, ActivityType::COMMERCIAL, $this->withholdingInput()), $this->userId);

        $this->taxpayer->update(['is_self_withholder' => true]);
        $self = new DeclarationInput(CalculationMode::MANUAL, $service->profileFor($this->taxpayer), CarbonImmutable::parse('2025-03-01'), withholdings: [
            new WithholdingInput('900123456', 'PROPIA', MoneyFactory::fromDecimalString('30000')),
        ]);
        $service->file($service->draft($this->taxpayer, FormType::SELF_WITHHOLDING, 2024, 6, ActivityType::COMMERCIAL, $self), $this->userId);

        // Last year's return: 40,000 advance for 2024 typed on line 30.
        $service->file($this->icaDraft($this->icaInput([30 => '40000']), 2023), $this->userId);

        $this->assertSame(
            [27 => '100000.00', 28 => '30000.00', 29 => '40000.00', 32 => '0.00'],
            array_map(fn ($amount) => MoneyFactory::toDecimalString($amount), app(IcaPrefill::class)->amounts($this->taxpayer->refresh(), 2024)),
        );

        // Line 27 is typed (50,000): kept and flagged; 28 and 29 are blank: prefilled.
        $draft = $this->icaDraft($this->icaInput(), 2024);

        $this->assertSame('50000.00', MoneyFactory::toDecimalString($draft->lineAmount(FormLine::WITHHOLDINGS)));
        $this->assertSame('30000.00', MoneyFactory::toDecimalString($draft->lineAmount(FormLine::SELF_WITHHOLDINGS)));
        $this->assertSame('40000.00', MoneyFactory::toDecimalString($draft->lineAmount(FormLine::PRIOR_ADVANCE)));
        $this->assertSame([27], array_keys(DeclarationInput::fromArray($draft->inputs)->editedPrefills()));
    }

    public function test_simple_transfers_are_recorded_once_and_linked_to_the_registered_taxpayer(): void
    {
        $transfers = app(SimpleRegimeTransfers::class);
        $amount = fn (string $value) => MoneyFactory::fromDecimalString($value);

        $transfer = $transfers->record('900.123.456', null, 2024, 2, $amount('100000'), $amount('15000'), $amount('2000'), CarbonImmutable::parse('2024-05-10'), 'DIAN-77', $this->userId);

        $this->assertSame($this->taxpayer->id, $transfer->taxpayer_id);
        $this->assertSame('117000.00', MoneyFactory::toDecimalString($transfer->total));
        $this->assertSame('117000.00', MoneyFactory::toDecimalString($transfers->totalFor($this->taxpayer, 2024)));
        $this->assertRefused('exceptions.office.ica_tax.simple_transfer_recorded', fn () => $transfers->record('900123456', null, 2024, 2, $amount('1'), $amount('0'), $amount('0'), CarbonImmutable::parse('2024-05-10'), 'DIAN-77'));
    }

    public function test_staff_record_simple_transfers_from_their_page(): void
    {
        $user = OfficeUserFactory::new()->create();

        $this->actingAs($user, 'office')
            ->post(route('office.treasury.ica_simple_transfers.store'), [
                'identification' => '700100200',
                'fiscal_year' => 2024,
                'period' => 1,
                'ica_amount' => '50000',
                'transferred_on' => '2024-03-01',
                'dian_reference' => 'DIAN-1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertNull(SimpleRegimeTransfer::query()->sole()->taxpayer_id);
        $this->actingAs($user, 'office')
            ->get(route('office.treasury.ica_simple_transfers.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('treasury/ica-tax/simple-transfers/Index')->has('transfers.data', 1));
    }

    private function withholdingInput(): DeclarationInput
    {
        return new DeclarationInput(CalculationMode::MANUAL, app(IcaFilingService::class)->profileFor($this->agent), CarbonImmutable::parse('2025-03-01'), withholdings: [
            new WithholdingInput('900.123.456', 'CONTRIBUYENTE RETENIDO', MoneyFactory::fromDecimalString('100000')),
            new WithholdingInput('1020304', 'PERSONA NATURAL', base: MoneyFactory::fromDecimalString('2000000'), ratePerMil: '10'),
        ]);
    }

    private function assertRefused(string $key, Closure $action): void
    {
        try {
            $action();
            $this->fail("Expected {$key}.");
        } catch (IcaTaxRefused $refused) {
            $this->assertSame($key, $refused->translationKey());
        }
    }
}
