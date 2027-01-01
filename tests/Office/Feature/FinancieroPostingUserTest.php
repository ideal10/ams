<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\PropertyTax\ExemptionKind;
use App\Office\Jobs\Treasury\PostAgreementPaymentVoucher;
use App\Office\Jobs\Treasury\PostSettlementVoucher;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\Ledger\LedgerEvent;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Services\Treasury\Financiero\FinancieroPostingUser;
use App\Office\Services\Treasury\PropertyTaxSettlementDocumentService;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Office\Feature\Concerns\MakesBillableProperty;
use Tests\Office\Feature\Concerns\MakesYearAmounts;
use Tests\TenantTestCase;

/**
 * The staff user AMS names (`user_document`) when it books or reverses an abono
 * or a settlement. The fake Financiero refuses a request that names nobody.
 */
class FinancieroPostingUserTest extends TenantTestCase
{
    use MakesBillableProperty;
    use MakesYearAmounts;

    private OfficeUser $creator;

    private OfficeUser $withdrawer;

    protected function setUp(): void
    {
        parent::setUp();

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();

        Carbon::setTestNow(Carbon::parse('2026-02-01 12:00:00'));
        Storage::fake('local');
        $this->financieroSpeaks();
        Http::fake(fn (Request $request) => filled($request->data()['user_document'] ?? null)
            ? Http::response(['ok' => true, 'outcome' => str_ends_with($request->url(), '-reversal') ? 'reversed' : 'booked', 'id_recibos' => [1], 'numerotipo' => 9])
            : Http::response(['ok' => false, 'code' => 'data.user_missing', 'message' => 'Falta el documento del usuario.'], 422));

        $this->creator = OfficeUserFactory::new()->create(['name' => 'Ana Creadora', 'identification_number' => '1010']);
        $this->withdrawer = OfficeUserFactory::new()->create(['name' => 'Beto Reversor', 'identification_number' => ' 2020 ']);
    }

    public function test_an_abono_names_who_recorded_it_and_its_reversal_who_reversed_it(): void
    {
        $payment = $this->abono();

        $this->actingAs($this->withdrawer, 'office');
        $payment->reverse();

        $this->assertSame([
            ['agreement-payment-voucher', '1010'],
            ['agreement-payment-voucher-reversal', '2020'],
        ], $this->sent());
    }

    public function test_annulling_the_agreement_names_who_annulled_it(): void
    {
        $payment = $this->abono();

        $this->actingAs($this->withdrawer, 'office');
        $payment->agreement->annul();

        $this->assertSame(['agreement-payment-voucher-reversal', '2020'], $this->sent()[1]);
    }

    public function test_an_exemption_names_who_created_annulled_and_restored_it(): void
    {
        $exemption = $this->exemption();
        $restorer = OfficeUserFactory::new()->create(['identification_number' => '3030']);

        $this->actingAs($this->withdrawer, 'office');
        app(PropertyTaxSettlementDocumentService::class)->annul($exemption);
        $this->actingAs($restorer, 'office');
        app(PropertyTaxSettlementDocumentService::class)->restore($exemption);

        $this->assertSame([
            ['exemption-vouchers', '1010'],
            ['exemption-voucher-reversal', '2020'],
            ['exemption-vouchers', '3030'],
        ], $this->sent());
    }

    public function test_a_retry_names_the_user_who_retries(): void
    {
        $this->creator->update(['identification_number' => null]);
        $this->abono();

        $this->retryAs($this->withdrawer, FinancieroPosting::sole());

        $this->assertSame([['agreement-payment-voucher', null], ['agreement-payment-voucher', '2020']], $this->sent());
        $this->assertSame(FinancieroPostingStatus::POSTED, FinancieroPosting::sole()->status);
    }

    public function test_without_any_identification_financiero_decides(): void
    {
        $this->creator->update(['identification_number' => ' ']);
        $this->abono();

        $posting = FinancieroPosting::sole();
        $this->assertSame([['agreement-payment-voucher', null]], $this->sent());
        $this->assertSame(FinancieroPostingStatus::FAILED, $posting->status);
        $this->assertSame('data.user_missing', $posting->error_code);
        $this->assertSame('Falta el documento del usuario.', $posting->last_error);
        $this->assertTrue($posting->isRetryable());

        // Once completed, anybody's retry goes out.
        $this->withdrawer->update(['identification_number' => null]);
        $this->creator->update(['identification_number' => '1010']);
        $this->retryAs($this->withdrawer, $posting);
        $this->assertSame(['agreement-payment-voucher', '1010'], $this->sent()[1]);
        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);
    }

    public function test_a_change_nobody_is_on_record_for_names_nobody_until_staff_retry_it(): void
    {
        $payment = $this->abono();
        // The bridge reverses payments as Financiero, not as a staff user.
        $this->app['auth']->forgetGuards();

        $payment->reverse();

        $reversal = FinancieroPosting::where('operation', FinancieroPostingOperation::VOUCHER_REVERSAL)->sole();
        $this->assertNull($reversal->requested_by);
        $this->assertSame(FinancieroPostingStatus::FAILED, $reversal->status);

        $this->retryAs($this->withdrawer, $reversal);
        $this->assertSame(FinancieroPostingStatus::POSTED, $reversal->fresh()->status);
    }

    public function test_the_row_keeps_who_asked_for_it_without_the_ledger(): void
    {
        $this->abono();
        LedgerEvent::query()->delete();

        $posting = FinancieroPosting::sole();

        $this->assertSame($this->creator->id, $posting->requested_by);
        $this->assertSame('1010', app(FinancieroPostingUser::class)->document($posting));
    }

    public function test_jobs_queued_before_the_posting_log_name_the_user_on_the_document_or_the_audit_trail(): void
    {
        $payment = $this->abono();
        $exemption = $this->exemption();
        $this->forgetPostingLog();

        PostAgreementPaymentVoucher::dispatchSync($payment);
        PostSettlementVoucher::dispatchSync($exemption);

        $this->assertSame([['agreement-payment-voucher', '1010'], ['exemption-vouchers', '1010']], array_slice($this->sent(), 2));

        $this->actingAs($this->withdrawer, 'office');
        $payment->reverse();
        app(PropertyTaxSettlementDocumentService::class)->annul($exemption);
        $this->forgetPostingLog();

        app()->call([new PostAgreementPaymentVoucher($payment, reversal: true), 'handle']);
        app()->call([new PostSettlementVoucher($exemption, reversal: true), 'handle']);

        $this->assertSame([['agreement-payment-voucher-reversal', '2020'], ['exemption-voucher-reversal', '2020']], array_slice($this->sent(), -2));
        $this->assertSame([FinancieroPostingStatus::POSTED], FinancieroPosting::pluck('status')->unique()->all());
    }

    public function test_an_annulment_from_when_it_was_a_soft_delete_still_names_its_author(): void
    {
        $exemption = $this->exemption();
        $this->forgetPostingLog();
        $exemption->forceFill(['annulled_at' => now()])->saveQuietly();
        $this->actingAs($this->withdrawer, 'office');
        activity()->performedOn($exemption)->event('deleted')->log('deleted');

        app()->call([new PostSettlementVoucher($exemption, reversal: true), 'handle']);

        $this->assertSame(['exemption-voucher-reversal', '2020'], last($this->sent()));
    }

    /**
     * Retries it as its screen does.
     */
    private function retryAs(OfficeUser $user, FinancieroPosting $posting): void
    {
        $this->actingAs($user, 'office')->post(route('office.treasury.financiero_postings.retry', $posting))->assertSessionHas('office.success');
    }

    private function abono(): AgreementPayment
    {
        $this->actingAs($this->creator, 'office');
        $agreement = Agreement::create(['consecutive' => 3, 'total_amount' => 600, 'year_amounts' => $this->yearAmounts(600), 'years' => [2024], 'agreed_at' => now()]);
        $installment = $agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 600]);

        return AgreementPayment::record($agreement, [$installment->id => 600], officeUserId: $this->creator->id);
    }

    private function exemption(): Exemption
    {
        $this->actingAs($this->creator, 'office');
        $property = $this->makeBillablePropertyForYears([now()->year]);
        // The service reads the creator from the request.
        request()->setUserResolver(fn () => $this->creator);

        return app(PropertyTaxSettlementDocumentService::class)->createExemption(
            Property::findOrFail($property->id),
            ExemptionKind::EXONERATION,
            [now()->year],
            UploadedFile::fake()->create('resolucion.pdf', 10),
        );
    }

    private function forgetPostingLog(): void
    {
        LedgerEvent::query()->delete();
        FinancieroPosting::query()->delete();
    }

    /**
     * @return list<array{string, string|null}> each call's endpoint and the document it named
     */
    private function sent(): array
    {
        return Http::recorded()->map(fn (array $call): array => [basename($call[0]->url()), $call[0]->data()['user_document'] ?? null])->values()->all();
    }
}
