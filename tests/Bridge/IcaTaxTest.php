<?php

namespace Tests\Bridge;

use App\Office\Calculators\Treasury\IcaTax\DeclarationInput;
use App\Office\Enums\Treasury\FinancieroDifferenceStatus;
use App\Office\Enums\Treasury\IcaTax\PaymentSlipStatus;
use App\Office\Models\Treasury\Financiero\FinancieroDifference;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Services\Treasury\Financiero\Comparison\FinancieroDifferences;
use App\Office\Services\Treasury\IcaTax\IcaFilingService;
use App\Office\Services\Treasury\IcaTax\PaymentSlipService;
use App\Office\Services\Treasury\Ledger\ImputationAllocator;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Database\Factories\Office\Models\Parties\PartyFactory;
use Database\Factories\Office\Models\Treasury\IcaTax\TaxpayerFactory;
use Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Office\Feature\Concerns\GeneratesIcaReturns;
use Tests\Office\Feature\Concerns\MakesIcaTaxSetup;

/**
 * The returns of industry and commerce, their corrections and their payment
 * slips, as they end in Financiero's books.
 */
#[Group('bridge')]
class IcaTaxTest extends BridgeTestCase
{
    use GeneratesIcaReturns;
    use MakesIcaTaxSetup;

    /** 665,000 + 100,000 + 13,000 less 50,000 withheld, as they are receivable and income. */
    private const array BOOKS = ['130501' => 615000, '130502' => 100000, '130503' => 13000, '240501' => 50000, '410501' => -665000, '410502' => -100000, '410503' => -13000];

    private IcaFilingService $filings;

    private PaymentSlipService $slips;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpIcaTax();
        $this->filings = app(IcaFilingService::class);
        $this->slips = app(PaymentSlipService::class);
    }

    public function test_a_return_is_booked_corrected_and_voided(): void
    {
        $declaration = $this->file($this->icaInput());
        $this->work();
        $this->assertSame(self::BOOKS, $this->balances());

        // 105 M at 7 per mil is 735,000, and 110,000 and 15,000 on it.
        $correction = $this->correct($declaration, $this->icaInput(income: '105000000'));
        $this->work();
        $this->assertSame(['130501' => 685000, '130502' => 110000, '130503' => 15000, '240501' => 50000, '410501' => -735000, '410502' => -110000, '410503' => -15000], $this->balances());

        $this->filings->void($correction, 'Error de digitación');
        $this->work();
        $this->assertSame(self::BOOKS, $this->balances());

        $this->filings->void($declaration->refresh(), 'Duplicada');
        $this->work();
        $this->assertSame([], $this->balances());
        $this->assertEverythingIsTold();
    }

    public function test_a_return_with_a_balance_in_favor_is_booked_and_corrected_to_one_that_owes(): void
    {
        // 778,000 less 1,000,000 withheld.
        $declaration = $this->file($this->icaInput([27 => '1000000']));
        $this->work();
        $this->assertSame(['130501' => -335000, '130502' => 100000, '130503' => 13000, '240501' => 1000000, '410501' => -665000, '410502' => -100000, '410503' => -13000], $this->balances());

        $correction = $this->correct($declaration, $this->icaInput());
        $this->work();
        $this->assertSame(self::BOOKS, $this->balances());

        $this->pay($correction);
        $this->work();
        $this->assertBooked(['728000']);
        $this->assertEverythingIsTold();
    }

    public function test_the_payment_of_a_slip_is_booked_undone_and_booked_again(): void
    {
        $slip = $this->pay($this->file($this->icaInput()));
        $this->work();
        $this->assertBooked(['728000']);
        $this->assertSame(0, $this->receivable());
        $budget = $this->budget();
        $this->assertSame([['ingreso' => '04', 'valor' => '615000'], ['ingreso' => '05', 'valor' => '100000'], ['ingreso' => '06', 'valor' => '13000']], $budget);

        $this->slips->undoPayment($slip);
        $this->work();
        $this->assertBooked([]);
        $this->assertSame(self::BOOKS, $this->balances());
        $this->assertSame([['estado' => 'N', 'comprobante' => '0']], $this->financiero->rows('SELECT r.estado, c.estado AS comprobante FROM tesoreciboscaja r JOIN comprobante_cab c ON c.tipo_comp = 5 AND c.numerotipo = r.id_recibos'));
        // Its budget lines stay, as those of any receipt annulled there do.
        $this->assertSame($budget, $this->budget());

        $this->slips->recordPayment($slip->refresh(), $slip->total, $this->today(), 'BANCO-2');
        $this->work();
        $this->assertBooked(['728000']);
        $this->assertSame(0, $this->receivable());
        $this->assertEverythingIsTold();
    }

    /**
     * @param  'loseNextCallTo'|'loseNextAnswerFrom'  $cut
     */
    #[DataProvider('cuts')]
    public function test_each_message_cut_on_its_way_is_booked_once(string $cut): void
    {
        $send = function (callable $change) use ($cut): mixed {
            $this->toFinanciero->{$cut}('/ica-tax-posting');
            $changed = $change();
            $this->work();
            $this->travel(1)->minutes();
            $this->work();

            return $changed;
        };

        $declaration = $send(fn (): Declaration => $this->file($this->icaInput()));
        $this->assertSame(self::BOOKS, $this->balances());
        $slip = $send(fn (): PaymentSlip => $this->pay($declaration));
        $this->assertBooked(['728000']);
        $send(fn (): PaymentSlip => $this->slips->undoPayment($slip));
        $this->assertBooked([]);
        $send(fn (): Declaration => $this->filings->void($declaration, 'Duplicada'));
        $this->assertSame([], $this->balances());
        $this->assertEverythingIsTold();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function cuts(): array
    {
        return ['before it arrives' => ['loseNextCallTo'], 'after it was done' => ['loseNextAnswerFrom']];
    }

    /** AMS undoes the payment, and it is made again, before Financiero hears of any of it. */
    public function test_what_happened_while_financiero_was_away_ends_as_ams_says(): void
    {
        $slip = $this->pay($this->file($this->icaInput()));
        $this->work();
        $this->toFinanciero->loseNextCallTo('/ica-tax-posting');
        $this->slips->undoPayment($slip);
        $this->work();
        $this->slips->recordPayment($slip->refresh(), $slip->total, $this->today(), 'BANCO-2');
        $this->work();
        $this->travel(1)->minutes();
        $this->maintain();

        $this->assertSame(PaymentSlipStatus::PAID, $slip->refresh()->status);
        $this->assertBooked(['728000']);
        $this->assertSame([['estado' => 'N'], ['estado' => 'S']], $this->financiero->rows('SELECT estado FROM tesoreciboscaja ORDER BY id_recibos'));
        $this->assertEverythingIsTold();
    }

    /** The screens there leave it to AMS, but its books may be changed otherwise. */
    public function test_a_receipt_annulled_there_is_found_and_booked_again(): void
    {
        $slip = $this->pay($this->file($this->icaInput()));
        $this->work();
        $this->financiero->books->exec("UPDATE comprobante_cab SET estado = '0' WHERE tipo_comp = 5");
        $this->financiero->books->exec("UPDATE tesoreciboscaja SET estado = 'N'");
        $this->assertSame([['booking_reversed_only_there', "ica_tax_payment_slip {$slip->id}"]], $this->compareTomorrow());

        $difference = app(FinancieroDifferences::class)->approve(FinancieroDifference::query()->where('status', FinancieroDifferenceStatus::OPEN)->sole(), $this->user);
        $this->work();

        $this->assertSame([FinancieroDifferenceStatus::REPAIRED, 1], [$difference->refresh()->status, $difference->posting->booking_cycle]);
        $this->assertBooked(['728000']);
        $this->assertEverythingIsTold();
    }

    /** Whatever the cents of their lines, both sides say the same. */
    public function test_many_made_up_returns_are_booked_as_they_say(): void
    {
        $collected = [];
        $favor = MoneyFactory::zero();

        foreach (range(1, 20) as $number) {
            $this->taxpayer = $this->otherTaxpayer($number);
            $declaration = $this->file($this->randomIcaReturn(isBookable: true));

            if ($number % 2 === 0) {
                $declaration = $this->correct($declaration, $this->randomIcaReturn(isBookable: true));
            }

            if (ImputationAllocator::total($this->slips->outstanding($declaration))->isPositive()) {
                $collected[] = $this->pay($declaration)->total;
            }

            $favor = $favor->add($declaration->favor_balance);
        }

        $this->work();

        $context = "Seed {$this->generatorSeed()}.";
        $total = array_reduce($collected, fn (Money $sum, Money $amount): Money => $sum->add($amount), MoneyFactory::zero());
        $this->assertSame(MoneyFactory::toDecimalString($total), $this->sum("SELECT SUM(valor) FROM tesoreciboscaja WHERE estado = 'S'"), $context);
        $this->assertSame(MoneyFactory::toDecimalString($total), $this->sum('SELECT SUM(valdebito - valcredito) FROM comprobante_det WHERE cuenta = 111005'), $context);
        // All of it is paid, so what stays receivable is what the entity owes them.
        $this->assertSame(MoneyFactory::toDecimalString($favor->negative()), $this->sum("SELECT SUM(valdebito - valcredito) FROM comprobante_det WHERE cuenta LIKE '1305%'"), $context);
        $this->assertSame('0.00', $this->sum('SELECT SUM(valdebito - valcredito) FROM comprobante_det'), $context);
        $this->assertEverythingIsTold();
    }

    private function file(DeclarationInput $input): Declaration
    {
        return $this->filings->file($this->icaDraft($input));
    }

    private function correct(Declaration $declaration, DeclarationInput $input): Declaration
    {
        $draft = $this->filings->correct($declaration);

        return $this->filings->file($this->filings->update($draft, $draft->activity_type, $input, 1));
    }

    private function pay(Declaration $declaration): PaymentSlip
    {
        $slip = $this->slips->issue($declaration, $this->today()->addDays(10));

        return $this->slips->recordPayment($slip, $slip->total, $this->today(), 'BANCO-1');
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(LocalDate::today());
    }

    private function otherTaxpayer(int $number): Taxpayer
    {
        return TaxpayerFactory::new()->create(['party_id' => PartyFactory::new()->legal()->create(['identification_number' => (string) (900_200_000 + $number)])->id]);
    }

    /**
     * What is left to collect in the books.
     */
    private function receivable(): int
    {
        return array_sum(array_filter($this->balances(), fn (int|string $account): bool => str_starts_with((string) $account, '1305'), ARRAY_FILTER_USE_KEY));
    }

    /**
     * @return list<array<string, string|null>>
     */
    private function budget(): array
    {
        return $this->financiero->rows('SELECT ingreso, valor FROM pptorecibocajappto ORDER BY ingreso');
    }

    private function sum(string $sql): string
    {
        return number_format(round((float) array_values($this->financiero->rows($sql)[0])[0], 2), 2, '.', '');
    }
}
