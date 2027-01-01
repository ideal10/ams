<?php

namespace Tests\Office\Feature\IcaTax;

use App\Office\Calculators\Treasury\IcaTax\DeclarationInput;
use App\Office\Calculators\Treasury\IcaTax\DeclarationResult;
use App\Office\Calculators\Treasury\IcaTax\IcaDeclarationEngine;
use App\Office\Calculators\Treasury\IcaTax\PostingComponent;
use App\Office\Enums\Treasury\IcaTax\ActivityType;
use App\Office\Enums\Treasury\IcaTax\CalculationMode;
use App\Office\Enums\Treasury\IcaTax\DeclarationStatus;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Exceptions\Treasury\IcaTax\IcaTaxRefused;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Services\Financiero\Bridge\Messages\IcaTaxPosting;
use App\Office\Services\Financiero\Treasury\FinancieroIcaTaxPosting;
use App\Office\Services\Treasury\IcaTax\DeclarationCharges;
use App\Office\Services\Treasury\IcaTax\IcaFilingService;
use App\Office\Services\Treasury\IcaTax\IcaRuleResolver;
use App\Office\Services\Treasury\IcaTax\PaymentSlipService;
use App\Office\Services\Treasury\Ledger\ImputationAllocator;
use App\Office\Services\Treasury\Ledger\LedgerEntry;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Database\Factories\Office\Models\Parties\PartyFactory;
use Database\Factories\Office\Models\Treasury\IcaTax\TaxpayerFactory;
use Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Office\Feature\Concerns\GeneratesIcaReturns;
use Tests\Office\Feature\Concerns\MakesIcaTaxSetup;
use Tests\TenantTestCase;

/**
 * What a return says is owed (line 40) is what it charges, books and collects,
 * to the cent.
 */
class IcaReturnsAddUpTest extends TenantTestCase
{
    use GeneratesIcaReturns;
    use MakesIcaTaxSetup;

    private const int RETURNS = 3000;

    private const int FILED_RETURNS = 40;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures();
        $this->travelTo('2025-03-01 15:00:00');
        $this->financieroBooksIca();
        $this->setUpIcaTax();
    }

    /**
     * Returns worked out by hand.
     *
     * @param  array<int, string>  $credits  by line number, from 8 on
     * @param  array<int, string>  $typed  the concept lines, sanctions, discount and interest
     * @param  array<string, string>  $charges  by ledger concept and code, in the order they are charged
     */
    #[DataProvider('handCheckedReturns')]
    public function test_a_return_charges_its_line_40(array $credits, array $typed, string $total, string $favor, array $charges): void
    {
        $declaration = $this->calculated($this->manualReturn($credits, $typed));

        $this->assertSame([$total, $favor], [MoneyFactory::toDecimalString($declaration->total_payable), MoneyFactory::toDecimalString($declaration->favor_balance)]);
        $this->assertSame($charges, $this->chargesOf($declaration));
    }

    /**
     * @return array<string, array{array<int, string>, array<int, string>, string, string, array<string, string>}>
     */
    public static function handCheckedReturns(): array
    {
        return [
            // 728,000 owed, as it is.
            'credits take from the first tax' => [[27 => '50000'], [20 => '665000', 21 => '100000', 23 => '13000'], '728000.00', '0.00', ['ica 04' => '615000.00', 'ica 05' => '100000.00', 'ica 06' => '13000.00']],
            // 115,300 is rounded down: the 300 come out of what is left of the tax.
            'rounding down lowers what is owed' => [[27 => '50000'], [20 => '165300'], '115000.00', '0.00', ['ica 04' => '115000.00']],
            // 115,500 is rounded up.
            'rounding up raises the first tax owed' => [[27 => '50000'], [20 => '165500'], '116000.00', '0.00', ['ica 04' => '116000.00']],
            // 100,000 + 210,300 − 100,000 = 210,300: the tax is gone, so the 300 come out of the sanction.
            'rounding down when the credits take the whole tax' => [[26 => '100000'], [20 => '100000', 31 => '210300'], '210000.00', '0.00', ['ica_sanction 00' => '210000.00']],
            'rounding up when the credits take the whole tax' => [[26 => '100000'], [20 => '100000', 31 => '210700'], '211000.00', '0.00', ['ica_sanction 00' => '211000.00']],
            // 400 owed are rounded to nothing.
            'rounding down all that is owed' => [[27 => '99600'], [20 => '100000'], '0.00', '0.00', []],
            'credits do not take the voluntary payment' => [[27 => '300000', 39 => '50000'], [20 => '100000'], '50000.00', '200000.00', ['ica 04' => '50000.00']],
            'the voluntary payment is in whole pesos' => [[27 => '100000', 39 => '1000.50'], [20 => '100000'], '1001.00', '0.00', ['ica 04' => '1001.00']],
            'a balance in favor charges nothing' => [[27 => '200000'], [20 => '5000'], '0.00', '195000.00', []],
            // The balance in favor does not pay the interest staff typed.
            'interest typed on a balance in favor' => [[27 => '200000'], [20 => '5000', 37 => '10000'], '10000.00', '195000.00', ['ica_interest P16' => '10000.00']],
            // 100,000 − 150,000 + 20,000 is below zero: nothing to pay, and nothing in favor either.
            'a discount above what is owed' => [[], [20 => '100000', 36 => '150000', 37 => '20000'], '0.00', '0.00', []],
            // 100,000 − 130,000 + 60,000: the discount goes on to the interest.
            'a discount above its tax' => [[], [20 => '100000', 36 => '130000', 37 => '60000'], '30000.00', '0.00', ['ica_interest P16' => '30000.00']],
        ];
    }

    public function test_made_up_returns_charge_and_book_their_line_40(): void
    {
        $seen = ['favor' => 0, 'nothing' => 0, 'rounded down' => 0, 'without tax' => 0, 'discount above' => 0, 'voluntary' => 0];
        $replaced = null;

        foreach (range(1, self::RETURNS) as $number) {
            $input = $this->randomIcaReturn();
            $declaration = $this->calculated($input);
            $context = "Seed {$this->generatorSeed()}, return {$number}: ".json_encode($input->toArray());

            app(DeclarationCharges::class)->assertAddUp($declaration);
            $entries = app(DeclarationCharges::class)->entries($declaration);
            $total = $declaration->total_payable;
            $voluntary = MoneyFactory::ceilToMajorUnit($input->amount(FormLine::VOLUNTARY_PAYMENT));

            $this->assertTrue(ImputationAllocator::total($entries)->equals($total), $context);
            $this->assertSame([], array_filter($entries, fn (LedgerEntry $entry): bool => ! $entry->amount->isPositive()), $context);

            if ($declaration->favor_balance->isPositive() && ! isset($input->overrides[FormLine::INTEREST->value]) && ! isset($input->overrides[FormLine::DISCOUNT->value])) {
                $this->assertTrue($total->equals($voluntary), $context);
            }

            // Booked by itself, and as the correction of the one before.
            $this->assertBooksWhatItSays($declaration, null, $context);
            $this->assertBooksWhatItSays($declaration, $replaced, $context);

            $seen['favor'] += (int) $declaration->favor_balance->isPositive();
            $seen['nothing'] += (int) $total->isZero();
            $seen['rounded down'] += (int) $declaration->rounding_adjustment->isNegative();
            $seen['without tax'] += (int) ($entries !== [] && $entries[0]->concept->category()->value !== 'tax');
            $seen['discount above'] += (int) $declaration->rounding_adjustment->greaterThanOrEqual(MoneyFactory::fromDecimalString('1000'));
            $seen['voluntary'] += (int) $voluntary->isPositive();
            $replaced = $declaration;
        }

        foreach ($seen as $case => $times) {
            $this->assertGreaterThan(10, $times, "Seed {$this->generatorSeed()}: too few returns of the case [{$case}].");
        }
    }

    public function test_made_up_returns_are_filed_corrected_and_collected_for_what_they_say(): void
    {
        $filings = app(IcaFilingService::class);
        $slips = app(PaymentSlipService::class);

        foreach (range(1, self::FILED_RETURNS) as $number) {
            $input = $this->randomIcaReturn();
            $context = "Seed {$this->generatorSeed()}, return {$number}: ".json_encode($input->toArray());
            $this->taxpayer = TaxpayerFactory::new()->create(['party_id' => PartyFactory::new()->legal()->create(['identification_number' => (string) (900_200_000 + $number)])->id]);

            $declaration = $filings->file($this->icaDraft($input));
            $this->assertTrue($this->owed($declaration)->equals($declaration->total_payable), $context);
            $collected = $this->collect($declaration, $context);
            $this->assertTrue($collected->equals($declaration->total_payable), $context);

            $correction = $filings->correct($declaration);
            $input = $this->randomIcaReturn();
            $context .= ' corrected to '.json_encode($input->toArray());
            $filings->update($correction, $correction->activity_type, $input, 1);
            $correction = $filings->file($correction);
            $difference = $correction->total_payable->subtract($declaration->total_payable);

            // The account moves by the difference; what was paid over it is not owed back by a slip.
            $this->assertTrue($this->balanceOf($declaration, $correction)->equals($difference), $context);

            $payload = FinancieroPosting::query()->where('postable_id', $correction->id)->sole()->payload;
            $this->assertSame([IcaTaxPosting::ADJUSTMENT, MoneyFactory::toDecimalString($difference)], [$payload['operation'], $payload['total']], $context);
            $this->assertSame(
                MoneyFactory::toDecimalString($difference->subtract($correction->favor_balance->subtract($declaration->favor_balance))),
                $this->sumOf($payload),
                $context,
            );
        }
    }

    public function test_a_line_typed_by_hand_whose_concept_is_not_set_up_is_not_filed(): void
    {
        $draft = $this->icaDraft($this->manualReturn([], [20 => '100000', 22 => '30000']));

        try {
            app(IcaFilingService::class)->file($draft);
            $this->fail('It was filed.');
        } catch (IcaTaxRefused $refused) {
            $this->assertSame('exceptions.office.ica_tax.does_not_add_up', $refused->translationKey());
        }

        $this->assertSame([DeclarationStatus::DRAFT, 0, 0], [$draft->refresh()->status, Transaction::query()->count(), FinancieroPosting::query()->count()]);

        // Nor when the rest leaves a balance in favor, where nothing shows in what is owed.
        app(IcaFilingService::class)->update($draft, $draft->activity_type, $this->manualReturn([27 => '500000'], [20 => '100000', 22 => '30000']), 1);
        $this->expectException(IcaTaxRefused::class);
        app(IcaFilingService::class)->file($draft);
    }

    /**
     * @param  array<int, string>  $credits
     * @param  array<int, string>  $typed
     */
    private function manualReturn(array $credits, array $typed): DeclarationInput
    {
        $concepts = array_map(fn (FormLine $line): int => $line->value, FormLine::conceptLines());
        $amounts = array_map(MoneyFactory::fromDecimalString(...), $typed);

        return new DeclarationInput(
            CalculationMode::MANUAL,
            app(IcaFilingService::class)->profileFor($this->taxpayer),
            CarbonImmutable::parse('2025-03-01'),
            amounts: array_map(MoneyFactory::fromDecimalString(...), $credits),
            manualAmounts: array_intersect_key($amounts, array_flip($concepts)),
            overrides: array_map(fn (Money $amount): array => ['amount' => $amount, 'reason' => 'Prueba'], array_diff_key($amounts, array_flip($concepts))),
        );
    }

    /**
     * The return as filing would leave it, not saved.
     */
    private function calculated(DeclarationInput $input): Declaration
    {
        static $rules = [];
        $rules[$this->name()] ??= app(IcaRuleResolver::class)->resolve(FormType::ANNUAL, 2024, $input->filedOn);
        /** @var DeclarationResult $result */
        $result = app(IcaDeclarationEngine::class)->calculate($input, $rules[$this->name()]);

        return new Declaration([
            'form_type' => FormType::ANNUAL,
            'fiscal_year' => 2024,
            'version' => 1,
            'number' => 1,
            'activity_type' => ActivityType::COMMERCIAL,
            'taxpayer_identification' => '900123456',
            'filed_on' => $input->filedOn,
            'favor_balance' => $result->line(FormLine::FAVOR_BALANCE),
            'total_payable' => $result->total,
            'rounding_adjustment' => $result->roundingAdjustment,
            'posting_components' => array_map(fn (PostingComponent $component): array => $component->toArray(), $result->components),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function chargesOf(Declaration $declaration): array
    {
        app(DeclarationCharges::class)->assertAddUp($declaration);

        return collect(app(DeclarationCharges::class)->entries($declaration))
            ->mapWithKeys(fn (LedgerEntry $entry): array => ["{$entry->concept->value} {$entry->conceptCode}" => MoneyFactory::toDecimalString($entry->amount)])
            ->all();
    }

    /**
     * Financiero refuses it otherwise.
     */
    private function assertBooksWhatItSays(Declaration $declaration, ?Declaration $replaced, string $context): void
    {
        $body = app(FinancieroIcaTaxPosting::class)->declaration($declaration->setRelation('replaces', $replaced), 'key')->body();

        $this->assertSame(
            MoneyFactory::toDecimalString(MoneyFactory::fromDecimalString($body['total'])->subtract(MoneyFactory::fromDecimalString($body['favor_balance']))),
            $this->sumOf($body),
            $context,
        );
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function sumOf(array $body): string
    {
        return MoneyFactory::toDecimalString(array_reduce(
            $body['lines'],
            fn (Money $sum, array $line): Money => $sum->add(MoneyFactory::fromDecimalString($line['amount'])),
            MoneyFactory::fromDecimalString($body['rounding_adjustment']),
        ));
    }

    /**
     * Issues and pays the slip of what is owed.
     */
    private function collect(Declaration $declaration, string $context): Money
    {
        $slips = app(PaymentSlipService::class);

        if (! $this->owed($declaration)->isPositive()) {
            return MoneyFactory::zero();
        }

        $slip = $slips->issue($declaration, CarbonImmutable::parse('2025-03-15'));
        $slips->recordPayment($slip, $slip->total, CarbonImmutable::parse('2025-03-01'), 'BANCO-1');
        $receipt = FinancieroPosting::query()->where('postable_type', (new PaymentSlip)->getMorphClass())->where('postable_id', $slip->id)->sole()->payload;

        $this->assertSame([MoneyFactory::toDecimalString($slip->total), MoneyFactory::toDecimalString($slip->total)], [$receipt['total'], $this->sumOf($receipt)], $context);
        $this->assertSame([], $slips->outstanding($declaration), $context);

        return $slip->total;
    }

    private function owed(Declaration $declaration): Money
    {
        return ImputationAllocator::total(app(PaymentSlipService::class)->outstanding($declaration));
    }

    /**
     * What the account of both versions and their slips ends in, below zero when more was paid.
     */
    private function balanceOf(Declaration ...$versions): Money
    {
        $sources = collect($versions)->flatMap(fn (Declaration $version) => [$version->id, ...$version->paymentSlips()->pluck('id')]);

        return Transaction::query()->whereIn('source_id', $sources)->with('lines')->get()
            ->flatMap->lines
            ->reduce(fn (Money $sum, $line): Money => $sum->add($line->amount), MoneyFactory::zero());
    }
}
