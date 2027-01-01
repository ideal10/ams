<?php

namespace Tests\Office\Feature\IcaTax;

use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Models\Treasury\Financiero\FinancieroDifference;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Services\Financiero\Bridge\Messages\IcaTaxPosting;
use App\Office\Services\Treasury\Financiero\Comparison\BookingComparison;
use App\Office\Services\Treasury\Financiero\Comparison\FinancieroComparison;
use App\Office\Services\Treasury\Financiero\Comparison\FinancieroDifferences;
use App\Office\Services\Treasury\IcaTax\IcaFilingService;
use App\Office\Services\Treasury\IcaTax\PaymentSlipService;
use Carbon\CarbonImmutable;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Office\Feature\Concerns\MakesIcaTaxSetup;
use Tests\TenantTestCase;

/**
 * The ICA returns and slips in the nightly comparison with Financiero.
 * Against the real Financiero it is in `tests/Bridge/IcaTaxTest`.
 */
class IcaComparisonTest extends TenantTestCase
{
    use MakesIcaTaxSetup;

    /** @var list<array<string, mixed>> Financiero's registry */
    private array $bookings = [];

    private Declaration $declaration;

    private Declaration $correction;

    private PaymentSlip $slip;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures();
        $this->travelTo('2025-03-01 15:00:00');
        $this->actingAs(OfficeUserFactory::new()->create(['identification_number' => '1010']), 'office');
        $this->financieroSpeaks(capabilities: [IcaTaxPosting::CAPABILITY, 'bridge_records', 'dry_run']);
        Http::fake(['*' => fn (Request $request) => Http::response(str_contains($request->url(), 'bridge-records')
            ? ['ok' => true, 'outcome' => 'listed', 'items' => (int) $request['after'] === 0 ? $this->bookings : [], 'next_after' => max(1, (int) $request['after'])]
            : ['ok' => true, 'outcome' => match (true) {
                $request->hasHeader('X-Bridge-Dry-Run') => 'would_book',
                $request['operation'] === 'void' => 'reversed',
                default => 'booked',
            }, 'code' => null, 'tipo_comp' => 3, 'numerotipo' => 81])]);
        $this->setUpIcaTax();

        $filings = app(IcaFilingService::class);
        $this->declaration = $filings->file($this->icaDraft());
        $slips = app(PaymentSlipService::class);
        $this->slip = $slips->issue($this->declaration, CarbonImmutable::parse('2025-03-15'));
        $slips->recordPayment($this->slip, $this->slip->total, CarbonImmutable::parse('2025-03-01'), 'BANCO-1');
        $draft = $filings->correct($this->declaration);
        $filings->update($draft, $draft->activity_type, $this->icaInput(income: '85000000'), 1);
        $this->correction = $filings->file($draft);

        // 595,000 + 89,000 + 12,000 − 50,000 = 646,000: 82,000 less.
        $this->bookings = [
            $this->booking($this->declaration, ['amount' => '728000', 'debit' => '828000', 'credit' => '828000']),
            $this->booking($this->slip, ['document_id' => strtoupper($this->slip->id), 'amount' => '728000', 'debit' => '728000', 'credit' => '728000']),
            $this->booking($this->correction, ['amount' => '-82000', 'debit' => '82000', 'credit' => '82000']),
        ];
        $this->travel(1)->days();
    }

    public function test_what_was_booked_as_ams_says_is_no_difference(): void
    {
        $this->compare();

        $this->assertSame([], $this->differences());
    }

    /**
     * @param  array<string, mixed>|null  $booking  what Financiero has instead; null when it has none
     */
    #[DataProvider('wrongBookings')]
    public function test_each_is_compared_with_its_booking(int $index, ?array $booking, string $kind): void
    {
        $document = [$this->declaration, $this->slip, $this->correction][$index];
        $this->bookings = $booking === null
            ? array_values(array_diff_key($this->bookings, [$index => true]))
            : array_replace($this->bookings, [$index => [...$this->bookings[$index], ...$booking]]);

        $this->compare();

        $this->assertSame([[$kind, "{$document->getMorphClass()} {$document->id}"]], $this->differences());
    }

    /**
     * @return array<string, array{int, array<string, mixed>|null, string}>
     */
    public static function wrongBookings(): array
    {
        return [
            'no accrual' => [0, null, 'booking_missing'],
            'an accrual for another total' => [0, ['amount' => '728001'], 'booking_amount'],
            'an accrual that does not balance' => [0, ['credit' => '827000'], 'booking_amount'],
            'no receipt' => [1, null, 'booking_missing'],
            'a receipt annulled there' => [1, ['active' => false, 'debit' => '0', 'credit' => '0'], 'booking_reversed_only_there'],
            'less money in the bank' => [1, ['debit' => '700000'], 'debit_not_receipt'],
            'a correction booked whole' => [2, ['amount' => '646000'], 'booking_amount'],
        ];
    }

    public function test_what_was_undone_and_still_counts_there_is_undone_again(): void
    {
        app(PaymentSlipService::class)->undoPayment($this->slip);
        app(IcaFilingService::class)->void($this->correction, 'Duplicada');
        $this->travel(1)->days();
        $this->compare();
        $this->assertSame([
            ['booking_active_after_reversal', "ica_tax_declaration {$this->correction->id}"],
            ['booking_active_after_reversal', "ica_tax_payment_slip {$this->slip->id}"],
        ], $this->differences());

        $difference = FinancieroDifference::query()->where('document_type', 'ica_tax_payment_slip')->sole();
        $approved = app(FinancieroDifferences::class)->approve($difference, auth('office')->user());

        $this->assertSame([FinancieroPostingStatus::POSTED, 'void', "ica_tax_payment_slip:{$this->slip->id}:voucher:0"], [$approved->posting->status, $approved->posting->payload['operation'], $approved->posting->payload['reverses_posting_key']]);
    }

    public function test_a_receipt_annulled_there_is_booked_again_in_its_next_cycle(): void
    {
        $this->bookings[1] = [...$this->bookings[1], 'active' => false, 'debit' => '0', 'credit' => '0'];
        $this->compare();

        $approved = app(FinancieroDifferences::class)->approve(FinancieroDifference::query()->sole(), auth('office')->user());

        $this->assertSame([1, FinancieroPostingStatus::POSTED, "ica_tax_payment_slip:{$this->slip->id}:voucher:1"], [$approved->posting->booking_cycle, $approved->posting->status, $approved->posting->payload['posting_key']]);
        // What Financiero was asked beforehand named that same cycle.
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('X-Bridge-Dry-Run') && $request['posting_key'] === "ica_tax_payment_slip:{$this->slip->id}:voucher:1");
    }

    private function compare(): void
    {
        app(FinancieroComparison::class)->record(BookingComparison::class);
    }

    /**
     * @return list<array{string, string}>
     */
    private function differences(): array
    {
        return FinancieroDifference::query()->orderBy('document_type')->get()
            ->map(fn (FinancieroDifference $difference): array => [$difference->kind->value, "{$difference->document_type} ".strtolower($difference->document_number)])->all();
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function booking(Declaration|PaymentSlip $document, array $changes): array
    {
        return [
            'id' => 1, 'document_type' => $document->getMorphClass(), 'document_id' => $document->id, 'booking_cycle' => 0, 'active' => true,
            'booked_on' => '2025-03-01', 'reversed_at' => null, 'vouchers' => [], ...$changes,
        ];
    }
}
