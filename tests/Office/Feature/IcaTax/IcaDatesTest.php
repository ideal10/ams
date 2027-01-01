<?php

namespace Tests\Office\Feature\IcaTax;

use App\Office\Enums\Treasury\IcaTax\InterestMode;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\InterestRate;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Services\Treasury\IcaTax\IcaFilingService;
use App\Office\Services\Treasury\IcaTax\PaymentSlipService;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Database\Factories\Office\Models\OfficeUserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;
use Tests\Office\Feature\Concerns\MakesIcaTaxSetup;
use Tests\TenantTestCase;

/**
 * At 23:30 in Bogotá UTC is already on the next day, and on 31 December on the
 * next year. Each test runs then, and ICA stays on the day it is there.
 */
class IcaDatesTest extends TenantTestCase
{
    use MakesIcaTaxSetup;

    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures();
        $this->financieroBooksIca();
        $this->user = OfficeUserFactory::new()->create(['identification_number' => '1010']);
        $this->actingAs($this->user, 'office');
    }

    /**
     * @return array<string, array{string, string, string}> the instant, the day it is and the next one
     */
    public static function lateEvenings(): array
    {
        return [
            'an ordinary day' => ['2025-06-11 04:30:00', '2025-06-10', '2025-06-11'],
            '31 December' => ['2026-01-01 04:30:00', '2025-12-31', '2026-01-01'],
        ];
    }

    #[DataProvider('lateEvenings')]
    public function test_a_return_is_filed_and_voided_on_the_day_it_is(string $instant, string $day, string $tomorrow): void
    {
        $this->travelTo($instant);
        $this->setUpIcaTax();
        $draft = $this->icaDraft($this->icaInput(filedOn: $day));

        $this->post(route('office.treasury.ica_declarations.file', $draft), ['filed_on' => $tomorrow])->assertSessionHasErrors('filed_on');
        $this->post(route('office.treasury.ica_declarations.file', $draft))->assertSessionHasNoErrors();

        $this->assertSame($day, $draft->refresh()->filed_on->toDateString());
        $this->assertSame($day, Transaction::query()->sole()->occurred_on->toDateString());
        $this->assertSame($day, FinancieroPosting::query()->sole()->payload['date']);

        Pdf::fake();
        $this->get(route('office.treasury.ica_declarations.download', $draft))->assertOk();
        Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf): bool => $pdf->contains(self::printed($day)));

        $this->post(route('office.treasury.ica_declarations.annul', $draft), ['reason' => 'Duplicada'])->assertSessionHasNoErrors();
        $this->assertSame([$day, $day], [FinancieroPosting::query()->latest('id')->first()->payload['date'], Transaction::query()->where('kind', 'reversal')->sole()->occurred_on->toDateString()]);
        $this->get(route('office.treasury.ica_declarations.show', $draft))
            ->assertInertia(fn ($page) => $page->where('declaration.voided_at', "{$day} 23:30:00")->where('declaration.filed_at', "{$day} 23:30:00"));
    }

    #[DataProvider('lateEvenings')]
    public function test_a_slip_is_issued_and_paid_on_the_day_it_is(string $instant, string $day, string $tomorrow): void
    {
        $this->travelTo($instant);
        $this->setUpIcaTax();
        $declaration = app(IcaFilingService::class)->file($this->icaDraft($this->icaInput(filedOn: $day)));

        $this->post(route('office.treasury.ica_payment_slips.store', $declaration), ['expires_on' => $day])->assertSessionHasNoErrors();
        $slip = $declaration->paymentSlips()->sole();
        $this->assertSame([$day, $day], [$slip->issued_on->toDateString(), $slip->expires_on->toDateString()]);

        Pdf::fake();
        $this->get(route('office.treasury.ica_payment_slips.download', $slip))->assertOk();
        Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf): bool => substr_count($pdf->getHtml(), self::printed($day)) >= 3);

        $payment = fn (string $paidOn): array => ['amount' => '728000', 'paid_on' => $paidOn, 'reference' => 'BANCO-1'];
        $this->post(route('office.treasury.ica_payment_slips.register_payment', $slip), $payment($tomorrow))->assertSessionHasErrors('paid_on');
        $this->post(route('office.treasury.ica_payment_slips.register_payment', $slip), $payment($day))->assertSessionHasNoErrors();
        $this->assertSame($day, FinancieroPosting::query()->where('postable_id', $slip->id)->sole()->payload['date']);
    }

    #[DataProvider('lateEvenings')]
    public function test_the_years_and_days_on_offer_are_the_ones_of_the_day_it_is(string $instant, string $day, string $tomorrow): void
    {
        $this->travelTo($instant);
        $this->setUpIcaTax();
        $year = (int) substr($day, 0, 4);

        $this->get(route('office.treasury.ica_reports.non_filers'))->assertInertia(fn ($page) => $page->where('year', $year - 1));
        $this->get(route('office.treasury.ica_reports.non_filers', ['year' => $year + 1]))->assertSessionHasErrors('year');

        $this->patch(route('office.treasury.ica_taxpayers.update', $this->taxpayer), ['status' => 'cancelled', 'cancelled_on' => $tomorrow])->assertSessionHasErrors('cancelled_on');
        $this->post(route('office.treasury.ica_simple_transfers.store'), ['fiscal_year' => $year + 1, 'transferred_on' => $tomorrow])->assertSessionHasErrors(['fiscal_year', 'transferred_on']);
        $this->post(route('office.treasury.ica_declarations.store'), ['fiscal_year' => $year + 1, 'filed_on' => $tomorrow])->assertSessionHasErrors(['fiscal_year', 'filed_on']);
    }

    /** It is overdue from the day after its due date on. */
    public function test_a_return_is_overdue_once_its_due_date_ended(): void
    {
        $this->travelTo('2025-06-11 04:30:00');
        $this->setUpIcaTax();
        $declaration = app(IcaFilingService::class)->file($this->icaDraft($this->icaInput(filedOn: '2025-06-10')));
        $isOverdue = fn (string $dueOn): bool => tap($this, fn () => $declaration->update(['due_on' => $dueOn]))
            ->get(route('office.treasury.ica_reports.late_payers', ['year' => 2024]))->inertiaProps('rows.0.is_overdue');

        $this->assertSame([false, true], [$isOverdue('2025-06-10'), $isOverdue('2025-06-09')]);
    }

    /** The day a slip expires is a whole day there: on the 1st, the rate is the one of its month. */
    public function test_the_interest_up_to_the_first_of_a_month_takes_its_rate(): void
    {
        $this->travelTo('2025-06-20 15:00:00');
        $this->setUpIcaTax();
        InterestRate::create(['applies_in_year' => 2025, 'applies_in_month' => 6, 'late_rate' => 0, 'current_rate' => 0]);
        InterestRate::create(['applies_in_year' => 2025, 'applies_in_month' => 7, 'late_rate' => 36.5, 'current_rate' => 0]);
        $declaration = app(IcaFilingService::class)->file($this->icaDraft($this->icaInput(filedOn: '2025-06-20')));
        $declaration->update(['interest_mode' => InterestMode::DAILY, 'due_on' => '2025-06-21']);

        // 0.1 % a day for ten days of 615,000, 100,000 and 13,000.
        $this->assertSame('7280.00', $this->interestUpTo($declaration, '2025-07-01'));
        $this->assertSame('0.00', $this->interestUpTo($declaration, '2025-06-30'));
    }

    private static function printed(string $day): string
    {
        return CarbonImmutable::parse($day)->format('d/m/Y');
    }

    private function interestUpTo(Declaration $declaration, string $day): string
    {
        return MoneyFactory::toDecimalString(app(PaymentSlipService::class)->issue($declaration, CarbonImmutable::parse($day))->interest);
    }
}
