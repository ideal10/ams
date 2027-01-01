<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Authorization\Permission;
use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\FinancieroPostingStatus;
use App\Office\Enums\Treasury\Ledger\TransactionKind;
use App\Office\Jobs\Treasury\ProcessFinancieroPosting;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\Ledger\TreasuryLedger;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Office\Feature\Concerns\MakesYearAmounts;
use Tests\TenantTestCase;

class FinancieroPostingControllerTest extends TenantTestCase
{
    use MakesYearAmounts;

    private OfficeUser $user;

    private AgreementPayment $payment;

    private bool $financieroRefuses = true;

    protected function setUp(): void
    {
        parent::setUp();

        // Written for the ledger and the posting log; `TenantFeaturesOffTest` covers them off.
        $this->enableTenantFeatures();

        $this->user = OfficeUserFactory::new()->create(['identification_number' => '1010']);
        Http::fake(fn () => $this->financieroRefuses
            ? Http::response(['error' => 'El período está cerrado.'], 422)
            : Http::response(['ok' => true, 'id_recibos' => [41]]));

        $agreement = Agreement::create(['consecutive' => 3, 'total_amount' => 600, 'year_amounts' => $this->yearAmounts(600), 'years' => [2024], 'agreed_at' => now()]);
        $installment = $agreement->installments()->create(['number' => 1, 'due_date' => now()->addMonth(), 'amount' => 600]);
        $this->payment = AgreementPayment::record($agreement, [$installment->id => 600], syncToFinanciero: false);

        // Recorded from Financiero, the abono starts as an external posting; these tests send it.
        FinancieroPosting::query()->delete();
    }

    private function failedPosting(): FinancieroPosting
    {
        $transaction = app(TreasuryLedger::class)->latestStanding($this->payment, TransactionKind::PAYMENT);

        return app(FinancieroPostingRecorder::class)->queue($this->payment, FinancieroPostingOperation::VOUCHER, $transaction)->refresh();
    }

    public function test_index_lists_postings_and_filters_those_needing_attention(): void
    {
        $failed = $this->failedPosting();
        $manual = app(FinancieroPostingRecorder::class)->manual($this->payment, 'booking');

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.financiero_postings.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/financiero-postings/Index')
                ->has('postings.data', 2)
                ->has('statuses')
                ->has('operations')
                ->has('sources'));

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.financiero_postings.index', ['status' => 'failed']))
            ->assertInertia(fn ($page) => $page
                ->has('postings.data', 1)
                ->where('postings.data.0.id', $failed->id)
                ->where('postings.data.0.source_label', 'Abono de acuerdo de pago')
                ->where('postings.data.0.retryable', true));

        $manual->update(['status' => FinancieroPostingStatus::RESOLVED]);

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.financiero_postings.index', ['attention' => '1']))
            ->assertInertia(fn ($page) => $page
                ->has('postings.data', 1)
                ->where('postings.data.0.id', $failed->id));
    }

    public function test_index_filters_by_the_taxpayers_identification(): void
    {
        $posting = $this->failedPosting();
        app(FinancieroPostingRecorder::class)->manual($this->payment, 'booking');
        $identification = $posting->transaction->account->taxpayer_identification;

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.financiero_postings.index', ['identification' => $identification]))
            ->assertInertia(fn ($page) => $page->has('postings.data', 1)->where('postings.data.0.id', $posting->id));

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.financiero_postings.index', ['identification' => 'nobody']))
            ->assertInertia(fn ($page) => $page->has('postings.data', 0));
    }

    public function test_index_rejects_an_unknown_status(): void
    {
        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.financiero_postings.index', ['status' => 'bogus']))
            ->assertSessionHasErrors('status');
    }

    public function test_show_lists_the_attempts_and_the_ledger_lines(): void
    {
        $posting = $this->failedPosting();

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.financiero_postings.show', $posting))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/financiero-postings/Show')
                ->where('posting.id', $posting->id)
                ->where('posting.status', 'failed')
                ->has('posting.attempt_log', 1)
                ->where('posting.attempt_log.0.outcome', 'failed')
                ->where('posting.transaction.kind', 'Pago')
                ->has('posting.transaction.lines'));
    }

    public function test_the_document_of_an_online_payment_has_its_amount_in_pesos(): void
    {
        $payment = ElectronicPayment::create([
            'status' => 'created', 'provider' => 'ecollect', 'external_reference' => '77', 'amount' => 17538998, 'currency' => 'COP',
            'payable_id' => $this->payment->id, 'payable_type' => $this->payment->getMorphClass(),
        ]);
        $posting = app(FinancieroPostingRecorder::class)->manual($payment, 'booking');

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.financiero_postings.show', $posting))
            ->assertInertia(fn ($page) => $page->where('posting.document', 'ecollect 77 — $ 17.538.998'));
    }

    public function test_retry_sends_a_failed_posting_again_on_behalf_of_the_user(): void
    {
        $posting = $this->failedPosting();
        $this->financieroRefuses = false;

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.financiero_postings.retry', $posting))
            ->assertRedirect()
            ->assertSessionHas('office.success');

        $posting->refresh();
        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->status);
        $this->assertSame($this->user->id, $posting->attemptLog()->latest('id')->first()->triggered_by);
    }

    public function test_a_posted_posting_cannot_be_retried(): void
    {
        $posting = $this->failedPosting();
        Queue::fake();
        $posting->update(['status' => FinancieroPostingStatus::POSTED]);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.financiero_postings.retry', $posting))
            ->assertSessionHas('office.error');

        Queue::assertNotPushed(ProcessFinancieroPosting::class);
    }

    public function test_retry_requires_the_retry_permission(): void
    {
        $posting = $this->failedPosting();
        Queue::fake();
        $viewer = OfficeUserFactory::new()->withPermissions(Permission::FinancieroPostingsView)->create();

        $this->actingAs($viewer, 'office')
            ->get(route('office.treasury.financiero_postings.show', $posting))
            ->assertOk();

        $this->actingAs($viewer, 'office')
            ->post(route('office.treasury.financiero_postings.retry', $posting))
            ->assertForbidden();

        Queue::assertNotPushed(ProcessFinancieroPosting::class);
    }

    public function test_resolve_marks_a_manual_booking_as_registered(): void
    {
        $posting = app(FinancieroPostingRecorder::class)->manual($this->payment, 'booking', ['external_reference' => 'X-1']);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.financiero_postings.resolve', $posting), [
                'financiero_reference' => 'RC-778',
                'note' => 'Registrado por caja.',
            ])
            ->assertRedirect()
            ->assertSessionHas('office.success');

        $posting->refresh();
        $this->assertSame(FinancieroPostingStatus::RESOLVED, $posting->status);
        $this->assertSame($this->user->id, $posting->resolved_by);
        $this->assertSame('Registrado por caja.', $posting->resolution_note);
        $this->assertSame(['external_reference' => 'X-1', 'manual_reference' => 'RC-778'], $posting->financiero_reference);
        $this->assertNotNull($posting->posted_at);
    }

    public function test_what_failed_or_waits_can_be_booked_by_hand_too(): void
    {
        foreach ([FinancieroPostingStatus::FAILED, FinancieroPostingStatus::WAITING] as $status) {
            $posting = $this->failedPosting();
            $posting->update(['status' => $status]);

            $this->actingAs($this->user, 'office')
                ->post(route('office.treasury.financiero_postings.resolve', $posting))
                ->assertSessionHas('office.success');

            $this->assertSame(FinancieroPostingStatus::RESOLVED, $posting->fresh()->status);
        }
    }

    public function test_what_was_booked_cannot_be_resolved(): void
    {
        $posting = $this->failedPosting();
        $posting->update(['status' => FinancieroPostingStatus::POSTED]);

        $this->actingAs($this->user, 'office')
            ->post(route('office.treasury.financiero_postings.resolve', $posting))
            ->assertSessionHas('office.error');

        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);
    }

    public function test_a_retry_does_not_wait_for_the_next_try(): void
    {
        $posting = $this->failedPosting();
        $posting->update(['status' => FinancieroPostingStatus::PENDING, 'next_attempt_at' => now()->addHour()]);
        $this->financieroRefuses = false;

        $this->actingAs($this->user, 'office')->post(route('office.treasury.financiero_postings.retry', $posting))->assertSessionHas('office.success');

        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);
    }

    public function test_while_the_entity_is_paused_only_the_message_that_found_out_can_be_retried(): void
    {
        $posting = $this->failedPosting();
        $state = FinancieroBridgeState::current();
        $state->update(['paused_at' => now(), 'paused_code' => 'config.token_invalid', 'paused_message' => 'Token inválido.', 'paused_by_posting_id' => '01OTHER']);
        $this->financieroRefuses = false;

        $this->actingAs($this->user, 'office')->post(route('office.treasury.financiero_postings.retry', $posting))
            ->assertSessionHas('office.error', 'Los envíos a Financiero están detenidos: Token inválido.');
        $this->assertSame(FinancieroPostingStatus::FAILED, $posting->fresh()->status);

        $state->update(['paused_by_posting_id' => $posting->id]);
        $this->actingAs($this->user, 'office')->post(route('office.treasury.financiero_postings.retry', $posting))->assertSessionHas('office.success');

        $this->assertSame(FinancieroPostingStatus::POSTED, $posting->fresh()->status);
        $this->assertFalse($state->fresh()->isPaused());
    }

    public function test_resolve_requires_the_resolve_permission(): void
    {
        $posting = app(FinancieroPostingRecorder::class)->manual($this->payment, 'booking');
        $retrier = OfficeUserFactory::new()->withPermissions(Permission::FinancieroPostingsView, Permission::FinancieroPostingsRetry)->create();

        $this->actingAs($retrier, 'office')
            ->post(route('office.treasury.financiero_postings.resolve', $posting))
            ->assertForbidden();

        $this->assertSame(FinancieroPostingStatus::MANUAL_REQUIRED, $posting->fresh()->status);
    }

    public function test_the_list_requires_the_view_permission(): void
    {
        $this->actingAs(OfficeUserFactory::new()->withoutRoles()->create(), 'office')
            ->get(route('office.treasury.financiero_postings.index'))
            ->assertForbidden();
    }
}
