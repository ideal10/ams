<?php

namespace Tests\Office\Feature\IcaTax;

use App\Office\Enums\Authorization\Permission;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\IcaTax\DeclarationStatus;
use App\Office\Enums\Treasury\IcaTax\InterestMode;
use App\Office\Enums\Treasury\IcaTax\PaymentSlipStatus;
use App\Office\Exceptions\Treasury\IcaTax\IcaTaxRefused;
use App\Office\Jobs\Treasury\BridgeMaintenance;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Models\Treasury\IcaTax\YearSetting;
use App\Office\Models\Treasury\InterestRate;
use App\Office\Models\Treasury\Ledger\Transaction;
use App\Office\Services\Financiero\Bridge\Messages\IcaTaxPosting;
use App\Office\Services\Financiero\Bridge\Messages\IcaTaxPostingReceipt;
use App\Office\Services\Treasury\Financiero\FinancieroPostingUser;
use App\Office\Services\Treasury\IcaTax\IcaFilingService;
use App\Office\Services\Treasury\IcaTax\PaymentSlipService;
use App\Office\Services\Treasury\Ledger\ImputationAllocator;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Office\Feature\Api\Financiero\Concerns\DeliversBridgeMessages;
use Tests\Office\Feature\Concerns\MakesIcaTaxSetup;
use Tests\TenantTestCase;

/**
 * The payment of a slip that staff recorded by mistake, undone in the ledger
 * and in Financiero, and recorded again; and what a correction does to the
 * slips of the version it replaces.
 */
class IcaSlipPaymentUndoTest extends TenantTestCase
{
    use DeliversBridgeMessages, MakesIcaTaxSetup;

    private OfficeUser $user;

    private PaymentSlipService $slips;

    private IcaFilingService $filings;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableTenantFeatures();
        $this->travelTo('2025-03-01 15:00:00');
        $this->financieroBooksIca();
        $this->setUpIcaTax();

        $this->user = OfficeUserFactory::new()->create(['identification_number' => '1010']);
        $this->actingAs($this->user, 'office');
        $this->slips = app(PaymentSlipService::class);
        $this->filings = app(IcaFilingService::class);
    }

    public function test_a_payment_is_undone_from_its_declaration_and_recorded_again(): void
    {
        $slip = $this->paidSlip();
        $this->travelTo('2025-03-06 04:30:00');

        $this->get(route('office.treasury.ica_declarations.show', $slip->declaration))
            ->assertInertia(fn ($page) => $page->where('declaration.payment_slips.0.can_undo_payment', true));
        $this->post(route('office.treasury.ica_payment_slips.undo_payment', $slip))->assertRedirect()->assertSessionHas('office.success');

        $slip->refresh();
        $this->assertSame([PaymentSlipStatus::OPEN, null, null], [$slip->status, $slip->paid_at, $slip->payment_reference]);
        $this->assertSame('728000.00', $this->owed($slip->declaration));
        $void = $this->postings($slip)[1]->payload;
        // Undone at 23:30 of the 5th.
        $this->assertSame(['void', '2025-03-05', null, '1010'], [$void['operation'], $void['date'], $void['reason'], $void['user_document']]);
        $this->assertSame(["ica_tax_payment_slip:{$slip->id}:voucher_reversal:0", "ica_tax_payment_slip:{$slip->id}:voucher:0"], [$void['posting_key'], $void['reverses_posting_key']]);

        $this->pay($slip, 'BANCO-2');
        $this->slips->undoPayment($slip);
        $this->pay($slip, 'BANCO-3');

        $this->assertSame([
            ['voucher', 0, IcaTaxPostingReceipt::TYPE, 'receipt'],
            ['voucher_reversal', 0, IcaTaxPosting::TYPE, 'void'],
            ['voucher', 1, IcaTaxPostingReceipt::TYPE, 'receipt'],
            ['voucher_reversal', 1, IcaTaxPosting::TYPE, 'void'],
            ['voucher', 2, IcaTaxPostingReceipt::TYPE, 'receipt'],
        ], array_map(fn (FinancieroPosting $posting): array => [$posting->operation->value, $posting->booking_cycle, $posting->type, $posting->payload['operation']], $this->postings($slip)));
        $this->assertSame("ica_tax_payment_slip:{$slip->id}:voucher:1", $this->postings($slip)[3]->payload['reverses_posting_key']);
        $this->assertSame([PaymentSlipStatus::PAID, '0.00'], [$slip->refresh()->status, $this->owed($slip->declaration)]);
    }

    /** Its reversal goes out after it is paid again, and still names the receipt it undoes. */
    public function test_a_late_reversal_names_its_own_receipt(): void
    {
        $slip = $this->paidSlip();
        $this->financieroSpeaks(capabilities: []);
        $this->slips->undoPayment($slip);
        $this->travel(2)->days();
        $this->pay($slip, 'BANCO-2');
        $this->assertSame([FinancieroPostingStatus::WAITING, FinancieroPostingStatus::WAITING], [$this->postings($slip)[1]->status, $this->postings($slip)[2]->status]);

        $this->financieroBooksIca();
        app()->call([new BridgeMaintenance($this->tenant->id), 'handle']);

        $reversal = $this->postings($slip)[1];
        $this->assertSame([FinancieroPostingStatus::POSTED, "ica_tax_payment_slip:{$slip->id}:voucher:0", '2025-03-01'], [$reversal->status, $reversal->payload['reverses_posting_key'], $reversal->payload['date']]);
    }

    public function test_a_payment_undone_before_its_receipt_went_out_sends_nothing(): void
    {
        $this->financieroSpeaks(capabilities: []);
        $issuer = OfficeUserFactory::new()->create(['identification_number' => '2020']);
        $slip = $this->slips->issue($this->filings->file($this->icaDraft()), CarbonImmutable::parse('2025-03-15'), $issuer->id);
        $this->pay($slip, 'BANCO-1');

        $this->slips->undoPayment($slip);
        $this->assertSame([FinancieroPostingStatus::SKIPPED], array_map(fn (FinancieroPosting $posting) => $posting->status, $this->postings($slip)));

        $this->pay($slip, 'BANCO-2');
        $receipt = $this->postings($slip)[0];
        $this->assertSame([FinancieroPostingStatus::WAITING, 0], [$receipt->status, $receipt->booking_cycle]);
        $this->assertTrue($receipt->transaction->is(Transaction::query()->where('source_id', $slip->id)->where('kind', 'payment')->whereDoesntHave('reversal')->sole()));
        Http::assertNothingSent();
    }

    /** With nobody on the posting, as before it was kept, the payment says who recorded it. */
    public function test_the_receipt_is_booked_by_whoever_recorded_the_payment(): void
    {
        $issuer = OfficeUserFactory::new()->create(['identification_number' => '2020']);
        $slip = $this->slips->issue($this->filings->file($this->icaDraft()), CarbonImmutable::parse('2025-03-15'), $issuer->id);
        $this->pay($slip, 'BANCO-1');
        $receipt = $this->postings($slip)[0];

        $receipt->update(['requested_by' => null]);
        $this->assertTrue($this->user->is(app(FinancieroPostingUser::class)->requester($receipt->fresh())));

        $receipt->transaction->update(['created_by' => null]);
        $this->assertNull(app(FinancieroPostingUser::class)->requester($receipt->fresh()));
    }

    public function test_its_posting_names_the_slip_with_its_amount_in_pesos(): void
    {
        $slip = $this->paidSlip();

        $this->get(route('office.treasury.financiero_postings.show', $this->postings($slip)[0]))
            ->assertInertia(fn ($page) => $page->where('posting.document', "Recibo Nro. {$slip->number} — $ 728.000"));
    }

    public function test_the_interest_of_the_slip_is_undone_and_charged_again(): void
    {
        InterestRate::create(['applies_in_year' => 2025, 'applies_in_month' => 3, 'late_rate' => 0.3, 'current_rate' => 0.2]);
        $declaration = $this->filings->file($this->icaDraft());
        $declaration->update(['interest_mode' => InterestMode::DAILY, 'due_on' => '2025-02-28']);
        $slip = $this->slips->issue($declaration, CarbonImmutable::parse('2025-03-31'));
        $this->assertTrue($slip->interest->isPositive());

        $this->pay($slip, 'BANCO-1');
        $this->assertSame('0.00', $this->owed($declaration));
        $this->slips->undoPayment($slip);
        $this->assertSame('728000.00', $this->owed($declaration));
        $this->pay($slip, 'BANCO-2');
        $this->assertSame('0.00', $this->owed($declaration));
    }

    public function test_the_slip_is_voided_when_it_may_not_be_open_again(): void
    {
        $declaration = $this->icaDraft();
        $declaration->update(['installments' => 2]);
        YearSetting::query()->update(['max_installments' => 2]);
        $declaration = $this->filings->file($declaration);
        $first = $this->slips->issue($declaration, CarbonImmutable::parse('2025-03-15'));
        $this->pay($first, 'BANCO-1');
        $second = $this->slips->issue($declaration, CarbonImmutable::parse('2025-03-15'));

        $this->slips->undoPayment($first);
        $this->assertSame([PaymentSlipStatus::VOIDED, PaymentSlipStatus::OPEN], [$first->refresh()->status, $second->refresh()->status]);
        $this->assertNotNull($first->voided_at);

        // Nor when its declaration was replaced meanwhile.
        $this->pay($second, 'BANCO-2');
        $this->assertSame(1, $this->slips->issue($declaration, CarbonImmutable::parse('2025-03-15'))->installment);
        $this->filings->file($this->filings->correct($declaration));
        $this->slips->undoPayment($second);
        $this->assertSame(PaymentSlipStatus::VOIDED, $second->refresh()->status);
        $this->assertSame('728000.00', $this->owed($declaration));
    }

    public function test_only_a_payment_staff_recorded_is_undone(): void
    {
        $slip = $this->slips->issue($this->filings->file($this->icaDraft()), CarbonImmutable::parse('2025-03-15'));
        $this->assertNotUndone($slip);

        $this->pay($slip, 'BANCO-1');
        PaymentSlip::query()->whereKey($slip->id)->update(['legacy_receipt_id' => 55]);
        $this->assertNotUndone($slip);
        PaymentSlip::query()->whereKey($slip->id)->update(['legacy_receipt_id' => null]);

        $this->actingAs(OfficeUserFactory::new()->withPermissions(Permission::TreasuryAccess, Permission::IcaDeclarationsView, Permission::IcaPaymentSlipsCreate)->create(), 'office')
            ->post(route('office.treasury.ica_payment_slips.undo_payment', $slip))->assertForbidden();
        $this->assertSame(PaymentSlipStatus::PAID, $slip->refresh()->status);
    }

    /** It would collect what the replaced version said. */
    public function test_a_correction_voids_the_open_slip_of_the_version_it_replaces(): void
    {
        $declaration = $this->filings->file($this->icaDraft());
        $slip = $this->slips->issue($declaration, CarbonImmutable::parse('2025-03-15'));
        $correction = $this->filings->correct($declaration);
        $this->assertSame(PaymentSlipStatus::OPEN, $slip->refresh()->status);

        $this->filings->file($correction);

        $this->assertSame([PaymentSlipStatus::VOIDED, DeclarationStatus::SUPERSEDED], [$slip->refresh()->status, $declaration->refresh()->status]);
        $this->assertNotNull($slip->voided_at);
    }

    /** Nobody may pay it any more: there is no return it is of. */
    public function test_voiding_a_return_voids_its_open_slip(): void
    {
        $slip = $this->paidSlip();
        $this->slips->undoPayment($slip);

        $declaration = $this->filings->void($slip->declaration, 'Duplicada');

        $this->assertSame([DeclarationStatus::VOIDED, PaymentSlipStatus::VOIDED], [$declaration->status, $slip->refresh()->status]);
        $this->assertNotNull($slip->voided_at);
        $this->expectExceptionObject(new IcaTaxRefused('exceptions.office.ica_tax.slip_not_open', ['number' => $slip->number]));
        $this->pay($slip, 'BANCO-2');
    }

    /** Nobody voids a return while the payment of its slip is being recorded: it would be left paid and voided. */
    public function test_a_return_is_not_voided_while_its_slip_is_being_paid(): void
    {
        $declaration = $this->filings->file($this->icaDraft());
        $slip = $this->slips->issue($declaration, CarbonImmutable::parse('2025-03-15'));
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            if ($query->connectionName === 'worker' && str_contains($query->sql, 'ica_tax_payment_slips')) {
                $queries[] = $query->sql;
            }
        });
        $this->meanwhile(
            fn (QueryExecuted $query): bool => $this->reads('ica_tax_payment_slips')($query) && str_contains($query->sql, 'for update'),
            fn () => $this->filings->void($declaration, 'Duplicada'),
        );

        $this->pay($slip, 'BANCO-1');

        // It waits for the return itself, before it looks for payments.
        $this->assertTrue($this->hadToWait);
        $this->assertSame([], $queries);
        $this->assertSame([PaymentSlipStatus::PAID, DeclarationStatus::FILED], [$slip->refresh()->status, $declaration->refresh()->status]);
        $this->expectExceptionObject(new IcaTaxRefused('exceptions.office.ica_tax.has_payments'));
        $this->filings->void($declaration, 'Duplicada');
    }

    private function paidSlip(): PaymentSlip
    {
        $slip = $this->slips->issue($this->filings->file($this->icaDraft()), CarbonImmutable::parse('2025-03-15'));
        $this->pay($slip, 'BANCO-1');

        return $slip->refresh();
    }

    private function pay(PaymentSlip $slip, string $reference): void
    {
        $this->slips->recordPayment($slip, $slip->total, CarbonImmutable::parse('2025-03-01'), $reference);
        $slip->refresh();
    }

    private function owed(Declaration $declaration): string
    {
        return MoneyFactory::toDecimalString(ImputationAllocator::total($this->slips->outstanding($declaration)));
    }

    /**
     * @return list<FinancieroPosting>
     */
    private function postings(PaymentSlip $slip): array
    {
        return FinancieroPosting::query()->where('postable_type', $slip->getMorphClass())->where('postable_id', $slip->id)->orderBy('id')->get()->all();
    }

    private function assertNotUndone(PaymentSlip $slip): void
    {
        $status = $slip->refresh()->status;

        try {
            $this->slips->undoPayment($slip);
            $this->fail('It was undone.');
        } catch (IcaTaxRefused $refused) {
            $this->assertSame('exceptions.office.ica_tax.slip_payment_not_undoable', $refused->translationKey());
        }

        $this->assertSame($status, $slip->refresh()->status);
        $this->assertNull($this->postings($slip)[1] ?? null);
    }
}
