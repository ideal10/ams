<?php

namespace Tests\Office\Feature\IcaTax;

use App\Enums\TenantFeature;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\IcaTax\DeclarationStatus;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\IcaTax\PaymentSlipStatus;
use App\Office\Enums\Treasury\IcaTax\TaxpayerStatus;
use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Exceptions\Treasury\IcaTax\IcaTaxRefused;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Models\Treasury\IcaTax\YearSetting;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use App\Office\Services\Treasury\IcaTax\IcaFilingService;
use App\Office\Services\Treasury\IcaTax\PaymentSlipService;
use App\Office\Services\Treasury\Ledger\ImputationAllocator;
use App\Office\Services\Treasury\Ledger\LedgerEntry;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Office\Feature\Concerns\MakesIcaTaxSetup;
use Tests\Office\Feature\Concerns\ReadsBridgeExamples;
use Tests\TenantTestCase;

class IcaFilingTest extends TenantTestCase
{
    use MakesIcaTaxSetup;
    use ReadsBridgeExamples;

    private string $userId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures();
        $this->travelTo('2025-03-01 10:00:00');
        $this->financieroBooksIca();

        $this->userId = OfficeUserFactory::new()->create(['identification_number' => '1010'])->id;
        $this->setUpIcaTax();
    }

    public function test_a_draft_is_worked_out_and_stored_with_its_lines(): void
    {
        $draft = $this->icaDraft();

        $this->assertSame(DeclarationStatus::DRAFT, $draft->status);
        $this->assertNull($draft->number);
        $this->assertSame('728000.00', MoneyFactory::toDecimalString($draft->total_payable));
        $this->assertSame('665000.00', MoneyFactory::toDecimalString($draft->lineAmount(FormLine::ICA_TAX)));
        $this->assertCount(count(FormLine::cases()), $draft->lines);
        $this->assertSame(0, FinancieroPosting::query()->count());
    }

    public function test_filing_numbers_the_return_charges_the_ledger_and_queues_its_posting(): void
    {
        $declaration = app(IcaFilingService::class)->file($this->icaDraft(), $this->userId);

        $this->assertSame(DeclarationStatus::FILED, $declaration->status);
        $this->assertSame(1, $declaration->number);
        $this->assertNotNull($declaration->in_force_key);
        $this->assertSame([
            ['ica', '04', '615000.00'],
            ['ica', '05', '100000.00'],
            ['ica', '06', '13000.00'],
        ], $this->owed($declaration));

        $account = TaxpayerAccount::query()->sole();
        $this->assertSame($this->taxpayer->party_id, $account->party_id);

        $posting = FinancieroPosting::query()->sole();
        $this->assertSame(FinancieroPostingOperation::VOUCHER, $posting->operation);
        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->status);
        $this->assertSame(self::shape(self::example('ica_tax_posting')['request']), self::shape($posting->payload));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/ica-tax-posting')
            && $request['operation'] === 'accrual'
            && $request['tercero'] === '900123456'
            && $request['total'] === '728000.00'
            && $request['lines'] === [
                ['code' => '04', 'amount' => '665000.00', 'label' => 'Impuesto de industria y comercio'],
                ['code' => '05', 'amount' => '100000.00', 'label' => 'Avisos y tableros'],
                ['code' => '06', 'amount' => '13000.00', 'label' => 'Sobretasa bomberil'],
                ['code' => 'P11', 'amount' => '-50000.00', 'label' => $request['lines'][3]['label']],
            ]);
    }

    public function test_only_one_draft_per_return_and_none_while_a_version_is_in_force(): void
    {
        $draft = $this->icaDraft();

        $this->assertRefused('exceptions.office.ica_tax.draft_exists', fn () => $this->icaDraft());

        app(IcaFilingService::class)->file($draft, $this->userId);

        $this->assertRefused('exceptions.office.ica_tax.already_in_force', fn () => $this->icaDraft());
    }

    public function test_a_correction_charges_only_the_difference_and_posts_an_adjustment(): void
    {
        $service = app(IcaFilingService::class);
        $original = $service->file($this->icaDraft(), $this->userId);

        $correction = $service->correct($original);
        $service->update($correction, $correction->activity_type, $this->icaInput(income: '105000000'), 1);
        $correction = $service->file($correction, $this->userId);

        $this->assertSame(2, $correction->version);
        $this->assertSame(DeclarationStatus::SUPERSEDED, $original->refresh()->status);
        $this->assertNull($original->in_force_key);
        // 105 M at 7 per mil is 735,000; avisos 110,000; bomberil 15,000 (2 % of 735,000 rounded to the thousand).
        $this->assertSame('810000.00', MoneyFactory::toDecimalString(ImputationAllocator::total($this->entries($correction))));
        Http::assertSent(fn (Request $request) => $request['operation'] === 'adjustment'
            && $request['replaces_number'] === 1
            && collect($request['lines'])->pluck('amount', 'code')->all() === ['04' => '70000.00', '05' => '10000.00', '06' => '2000.00']);
    }

    public function test_voiding_a_correction_puts_the_previous_version_back_in_force(): void
    {
        $service = app(IcaFilingService::class);
        $original = $service->file($this->icaDraft(), $this->userId);
        $correction = $service->correct($original);
        $service->update($correction, $correction->activity_type, $this->icaInput(income: '105000000'), 1);
        $correction = $service->file($correction, $this->userId);

        $service->void($correction, 'Error de digitación', $this->userId);

        $this->assertSame(DeclarationStatus::VOIDED, $correction->refresh()->status);
        $this->assertSame(DeclarationStatus::FILED, $original->refresh()->status);
        $this->assertNotNull($original->in_force_key);
        $this->assertSame('728000.00', MoneyFactory::toDecimalString(ImputationAllocator::total($this->entries($original))));
        $this->assertSame(1, FinancieroPosting::query()->where('operation', FinancieroPostingOperation::VOUCHER_REVERSAL)->count());
        Http::assertSent(fn (Request $request) => $request['operation'] === 'void' && $request['reason'] === 'Error de digitación');
    }

    public function test_a_slip_is_paid_into_the_ledger_and_posted_as_a_receipt(): void
    {
        $declaration = app(IcaFilingService::class)->file($this->icaDraft(), $this->userId);
        $slips = app(PaymentSlipService::class);

        $slip = $slips->issue($declaration, CarbonImmutable::parse('2025-03-15'), $this->userId);
        $this->assertSame('728000.00', MoneyFactory::toDecimalString($slip->total));
        $this->assertSame(PaymentSlipStatus::OPEN, $slip->status);

        $slips->recordPayment($slip, MoneyFactory::fromDecimalString('728000'), CarbonImmutable::parse('2025-03-10'), 'BANCO-1', $this->userId);

        $this->assertSame(PaymentSlipStatus::PAID, $slip->refresh()->status);
        $this->assertSame([], $slips->outstanding($declaration));
        Http::assertSent(fn (Request $request) => $request['operation'] === 'receipt'
            && array_keys($request->data()) === array_keys(self::example('ica_tax_posting_receipt')['request'])
            && $request['slip']['number'] === $slip->number
            && $request['total'] === '728000.00');

        // Paid again with the same reference: nothing changes.
        $slips->recordPayment($slip, MoneyFactory::fromDecimalString('728000'), CarbonImmutable::parse('2025-03-10'), 'BANCO-1', $this->userId);
        $this->assertSame(1, FinancieroPosting::query()->where('postable_type', (new PaymentSlip)->getMorphClass())->count());

        $this->assertRefused('exceptions.office.ica_tax.has_payments', fn () => app(IcaFilingService::class)->void($declaration, 'x', $this->userId));
    }

    public function test_a_payment_that_does_not_match_the_slip_is_refused(): void
    {
        $declaration = app(IcaFilingService::class)->file($this->icaDraft(), $this->userId);
        $slip = app(PaymentSlipService::class)->issue($declaration, CarbonImmutable::parse('2025-03-15'), $this->userId);

        $this->assertRefused('exceptions.office.ica_tax.slip_amount_mismatch', fn () => app(PaymentSlipService::class)
            ->recordPayment($slip, MoneyFactory::fromDecimalString('700000'), CarbonImmutable::parse('2025-03-10'), 'BANCO-2', $this->userId));
        $this->assertRefused('exceptions.office.ica_tax.slip_not_open', fn () => app(PaymentSlipService::class)
            ->recordPayment($slip, MoneyFactory::fromDecimalString('728000'), CarbonImmutable::parse('2025-03-16'), 'BANCO-2', $this->userId));
    }

    public function test_slip_numbers_start_above_imported_declaration_numbers(): void
    {
        $declaration = app(IcaFilingService::class)->file($this->icaDraft(), $this->userId);
        Declaration::query()->whereKey($declaration->id)->update(['number' => 5000, 'legacy_id' => 'L-1']);

        $slip = app(PaymentSlipService::class)->issue($declaration->refresh(), CarbonImmutable::parse('2025-03-15'), $this->userId);

        $this->assertSame(5001, $slip->number);
    }

    public function test_installments_split_what_is_owed(): void
    {
        $declaration = $this->icaDraft();
        $declaration->update(['installments' => 2]);
        YearSetting::query()->update(['max_installments' => 2]);
        $declaration = app(IcaFilingService::class)->file($declaration, $this->userId);

        $slip = app(PaymentSlipService::class)->issue($declaration, CarbonImmutable::parse('2025-03-15'), $this->userId);

        $this->assertSame(1, $slip->installment);
        $this->assertSame('364000.00', MoneyFactory::toDecimalString($slip->total));
    }

    public function test_a_cancelled_taxpayer_cannot_file(): void
    {
        $this->taxpayer->update(['status' => TaxpayerStatus::CANCELLED, 'cancelled_on' => '2024-12-31']);

        $this->assertRefused('exceptions.office.ica_tax.taxpayer_cancelled', fn () => $this->icaDraft());
    }

    public function test_a_balance_in_favor_is_told_apart_from_the_total(): void
    {
        $declaration = app(IcaFilingService::class)->file($this->icaDraft($this->icaInput([27 => '1000000'])), $this->userId);

        // 778,000 of tax less 1,000,000 withheld.
        $payload = FinancieroPosting::query()->sole()->payload;
        $this->assertSame(['0.00', '222000.00', '0.00'], [$payload['total'], $payload['favor_balance'], $payload['rounding_adjustment']]);
        $this->assertSame(-222000.0, array_sum(array_column($payload['lines'], 'amount')));
        $this->assertSame([], $this->owed($declaration));
    }

    public function test_the_filing_waits_for_a_financiero_that_can_take_it(): void
    {
        $this->financieroSpeaks(capabilities: []);

        app(IcaFilingService::class)->file($this->icaDraft(), $this->userId);

        $posting = FinancieroPosting::query()->sole();
        $this->assertSame([FinancieroPostingStatus::WAITING, 'ica_tax_posting'], [$posting->status, $posting->capability]);
        Http::assertNothingSent();
    }

    public function test_filing_needs_the_features_ica_depends_on(): void
    {
        $draft = $this->icaDraft();
        TenantFeature::TreasuryLedger->deactivate($this->tenant);

        $this->assertRefused('exceptions.office.ica_tax.needs_feature', fn () => app(IcaFilingService::class)->file($draft, $this->userId));
        $this->assertSame(DeclarationStatus::DRAFT, $draft->refresh()->status);
    }

    /**
     * @return list<array{0: string, 1: string|null, 2: string}>
     */
    private function owed(Declaration $declaration): array
    {
        return array_map(fn (LedgerEntry $entry) => [
            $entry->concept === LedgerConcept::ICA ? 'ica' : $entry->concept->value,
            $entry->conceptCode,
            MoneyFactory::toDecimalString($entry->amount),
        ], $this->entries($declaration));
    }

    /**
     * @return list<LedgerEntry>
     */
    private function entries(Declaration $declaration): array
    {
        return app(PaymentSlipService::class)->outstanding($declaration);
    }

    private function assertRefused(string $key, callable $action): void
    {
        try {
            $action();
        } catch (IcaTaxRefused $refused) {
            $this->assertSame($key, $refused->translationKey());

            return;
        }

        $this->fail("Expected the action to be refused with [{$key}].");
    }
}
