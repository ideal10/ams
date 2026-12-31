<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Authorization\Permission;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use Database\Factories\Office\Models\Treasury\IcaPaymentFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Testing\TestResponse;
use Money\Money;
use Tests\TenantTestCase;

class ElectronicPaymentControllerTest extends TenantTestCase
{
    private OfficeUser $user;

    private Property $property;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = OfficeUser::factory()->withPermissions(Permission::ElectronicPaymentsView)->create();
        $this->property = PropertyFactory::new()->create();
    }

    public function test_the_list_names_what_each_payment_is_for(): void
    {
        $payments = $this->onePaymentOfEachKind();

        $rows = collect($this->index()->assertOk()->inertiaProps('payments.data'))->keyBy('id');

        $this->assertSame(
            [
                'invoice' => ['property_tax', 'Factura 12', $this->property->cadastral_code, null],
                'authorized' => ['property_tax', 'Factura autorizada 13', $this->property->cadastral_code, null],
                'ica' => ['ica_tax', 'Liquidación de ICA 77, cuota 2 de 4', null, '900111222'],
                'agreement' => ['agreement_installment', 'Acuerdo 52, cuota 3 de 9', '000300030018000', '900555111'],
                'other' => ['other_collection', 'Recaudo 88', null, '900333444'],
                'unidentified' => ['unidentified', null, null, null],
            ],
            array_map(fn (ElectronicPayment $payment): array => [
                $rows[$payment->id]['kind'],
                $rows[$payment->id]['concept'],
                $rows[$payment->id]['cadastral_code'],
                $rows[$payment->id]['taxpayer'],
            ], $payments),
        );
        $this->assertSame('100000.00', $rows[$payments['invoice']->id]['amount']);
        $this->assertSame('En proceso', $rows[$payments['invoice']->id]['status_label']);
    }

    public function test_every_kind_can_be_filtered_and_none_is_left_out(): void
    {
        $payments = $this->onePaymentOfEachKind();

        $this->assertListed([$payments['invoice'], $payments['authorized']], ['kind' => 'property_tax']);
        $this->assertListed([$payments['ica']], ['kind' => 'ica_tax']);
        $this->assertListed([$payments['agreement']], ['kind' => 'agreement_installment']);
        $this->assertListed([$payments['other']], ['kind' => 'other_collection']);
        $this->assertListed([$payments['unidentified']], ['kind' => 'unidentified']);
    }

    public function test_it_searches_by_payment_document_and_property(): void
    {
        $payments = $this->onePaymentOfEachKind();

        $this->assertListed([$payments['invoice']], ['search' => 'TICKET-invoice']);
        $this->assertListed([$payments['ica']], ['search' => '900111222']);
        $this->assertListed([$payments['invoice'], $payments['authorized']], ['search' => $this->property->cadastral_code]);
        $this->assertListed([$payments['other']], ['search' => $payments['other']->id]);
        $this->assertListed([], ['search' => 'TICKET-invoice', 'kind' => 'ica_tax']);
    }

    public function test_it_filters_by_status_and_date(): void
    {
        $old = $this->payment('old', $this->invoice(Invoice::class, 1), ['status' => TransactionStatus::SUCCEEDED]);
        $old->timestamps = false;
        $old->forceFill(['created_at' => '2026-10-01 10:00:00'])->save();
        $new = $this->payment('new', $this->invoice(Invoice::class, 2));

        $this->assertListed([$old], ['status' => 'succeeded']);
        $this->assertListed([$old], ['from' => '2026-10-01', 'to' => '2026-10-01']);
        $this->assertListed([$new], ['from' => '2026-10-02']);
        $this->index(['status' => 'nonsense'])->assertSessionHasErrors('status');
    }

    public function test_the_page_shows_the_document_and_a_history_without_raw_data(): void
    {
        $invoice = $this->invoice(Invoice::class, 12);
        $payment = $this->payment('invoice', $invoice);
        $payment->insertServiceData('ecollect_agent_notification', ['PayerName' => 'Juana Secreta']);
        $payment->insertServiceData('update_transaction', ['exception' => "RuntimeException: Monto distinto in /app/app/Foo.php:12\nStack trace:\n#0 secreto"]);
        $payment->insertServiceData('something_new', []);
        $payment->save();

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.electronic_payments.show', $payment))
            ->assertOk()
            ->assertDontSee('Juana Secreta')
            ->assertDontSee('Stack trace')
            ->assertInertia(fn ($page) => $page
                ->component('treasury/electronic-payments/Show')
                ->where('payment.document.type', 'invoice')
                ->where('payment.document.id', $invoice->id)
                ->where('payment.document.property_id', $this->property->id)
                ->where('payment.history.0.label', 'Notificación de pago de eCollect')
                ->where('payment.history.0.failed', false)
                ->where('payment.history.1.failed', true)
                ->where('payment.history.1.detail', 'Monto distinto')
                ->where('payment.history.2.label', 'something_new'));
    }

    public function test_payments_of_an_annulled_invoice_or_a_removed_property_are_still_shown(): void
    {
        $invoice = $this->invoice(Invoice::class, 12);
        $payment = $this->payment('invoice', $invoice, ['status' => TransactionStatus::EXPIRED]);
        $invoice->annul();
        $this->property->delete();

        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.electronic_payments.show', $payment))
            ->assertInertia(fn ($page) => $page
                ->where('payment.cadastral_code', $this->property->cadastral_code)
                ->whereNot('payment.document.annulled_at', null));
    }

    public function test_a_payment_without_a_document_has_a_page_too(): void
    {
        $this->actingAs($this->user, 'office')
            ->get(route('office.treasury.electronic_payments.show', $this->payment('unidentified')))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('payment.document', null)->where('payment.concept', null));
    }

    public function test_it_needs_its_permission(): void
    {
        $user = OfficeUser::factory()->withPermissions(Permission::InvoicesView)->create();

        $this->actingAs($user, 'office')->get(route('office.treasury.electronic_payments.index'))->assertForbidden();
        $this->actingAs($user, 'office')->get(route('office.treasury.electronic_payments.show', $this->payment('x')))->assertForbidden();
    }

    /**
     * @return array<string, ElectronicPayment>
     */
    private function onePaymentOfEachKind(): array
    {
        $agreement = $this->payment('agreement', attributes: ['external_reference' => 'financiero-agreement:52:installment:3']);
        $agreement->insertServiceData('financiero_agreement_installment', [
            'idacuerdo' => 52, 'installment' => 3, 'installments' => 9, 'tercero' => '900555111', 'codcatastral' => '000300030018000',
        ]);
        $agreement->save();

        $other = $this->payment('other', attributes: ['external_reference' => 'financiero-other-collection:88']);
        $other->insertServiceData('financiero_other_collection', ['id_recaudo' => 88, 'tercero' => '900333444']);
        $other->save();

        return [
            'invoice' => $this->payment('invoice', $this->invoice(Invoice::class, 12)),
            'authorized' => $this->payment('authorized', $this->invoice(AuthorizedInvoice::class, 13)),
            'ica' => $this->payment('ica', IcaPaymentFactory::new()->create([
                'financiero_liquidation_id' => 77, 'installment' => 2, 'installments' => 4, 'taxpayer_identification' => '900111222',
            ])),
            'agreement' => $agreement,
            'other' => $other,
            'unidentified' => $this->payment('unidentified'),
        ];
    }

    /**
     * @param  class-string<Invoice|AuthorizedInvoice>  $class
     */
    private function invoice(string $class, int $consecutive): Model
    {
        return $class::create([
            'property_id' => $this->property->id,
            'consecutive' => $consecutive,
            'amount' => Money::COP(10000000),
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function payment(string $name, ?Model $payable = null, array $attributes = []): ElectronicPayment
    {
        $payment = new ElectronicPayment([
            'status' => TransactionStatus::PROCESSING,
            'provider' => 'ecollect',
            'amount' => Money::COP(10000000),
            'currency' => 'COP',
            ...$attributes,
        ]);

        if ($payable !== null) {
            $payment->payable()->associate($payable);
        }

        $payment->forceFill(['service_transaction_id' => "TICKET-{$name}"])->save();

        return $payment;
    }

    /**
     * @param  array<string, string>  $query
     */
    private function index(array $query = []): TestResponse
    {
        return $this->actingAs($this->user, 'office')->get(route('office.treasury.electronic_payments.index', $query));
    }

    /**
     * @param  list<ElectronicPayment>  $payments
     * @param  array<string, string>  $query
     */
    private function assertListed(array $payments, array $query): void
    {
        $this->assertEqualsCanonicalizing(
            array_map(fn (ElectronicPayment $payment): string => $payment->id, $payments),
            array_column($this->index($query)->inertiaProps('payments.data'), 'id'),
        );
    }
}
