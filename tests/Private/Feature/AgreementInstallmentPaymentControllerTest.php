<?php

namespace Tests\Private\Feature;

use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\ElectronicPayment;
use Database\Factories\Private\Models\PrivateUserFactory;
use Tests\TenantTestCase;

class AgreementInstallmentPaymentControllerTest extends TenantTestCase
{
    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
    }

    private function recordPayment(int $agreement, int $installment, string $paidAt, TransactionStatus $status = TransactionStatus::SUCCEEDED, ?string $externalReference = null): ElectronicPayment
    {
        $payment = new ElectronicPayment(['status' => $status, 'provider' => 'ecollect', 'amount' => 1205369, 'currency' => 'COP']);
        $payment->forceFill([
            'external_reference' => $externalReference ?? "financiero-agreement:{$agreement}:installment:{$installment}",
            'service_transaction_id' => "TICKET-{$agreement}-{$installment}",
            'processed_at' => $paidAt,
        ]);
        $payment->insertServiceData('financiero_agreement_installment', [
            'idacuerdo' => $agreement,
            'tercero' => '900555111',
            'codcatastral' => '000300030018000',
            'installment' => $installment,
            'installments' => 9,
        ]);
        $payment->save();

        return $payment;
    }

    public function test_index_lists_the_agreement_installments_paid_online(): void
    {
        $payment = $this->recordPayment(52, 3, '2026-11-17 10:00:00');

        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.agreement_installment_payments.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('treasury/agreement-installment-payments/Index')
                ->has('payments.data', 1)
                ->where('payments.data.0.id', $payment->id)
                ->where('payments.data.0.ticket', 'TICKET-52-3')
                ->where('payments.data.0.agreement', 52)
                ->where('payments.data.0.installment', 3)
                ->where('payments.data.0.installments', 9)
                ->where('payments.data.0.taxpayer', '900555111')
                ->where('payments.data.0.cadastral_code', '000300030018000')
                ->where('payments.data.0.amount', '1205369.00'));
    }

    public function test_index_leaves_out_other_electronic_payments_and_rejected_notifications(): void
    {
        $this->recordPayment(52, 3, '2026-11-17 10:00:00');
        $this->recordPayment(53, 1, '2026-11-17 10:00:00', TransactionStatus::ERROR);
        $this->recordPayment(54, 1, '2026-11-17 10:00:00', externalReference: 'something-else:54');

        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.agreement_installment_payments.index'))
            ->assertInertia(fn ($page) => $page->has('payments.data', 1)->where('payments.data.0.agreement', 52));
    }

    public function test_index_filters_by_agreement_and_payment_date(): void
    {
        $this->recordPayment(5, 1, '2026-10-01 10:00:00');
        $this->recordPayment(52, 1, '2026-10-01 10:00:00');
        $this->recordPayment(52, 2, '2026-11-17 10:00:00');

        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.agreement_installment_payments.index', ['agreement' => '5']))
            ->assertInertia(fn ($page) => $page->has('payments.data', 1)->where('payments.data.0.agreement', 5));

        $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.agreement_installment_payments.index', ['from' => '2026-11-01', 'to' => '2026-11-30']))
            ->assertInertia(fn ($page) => $page->has('payments.data', 1)->where('payments.data.0.installment', 2));
    }
}
