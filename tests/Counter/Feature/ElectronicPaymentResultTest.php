<?php

namespace Tests\Counter\Feature;

use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Support\Money\MoneyFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Testing\TestResponse;
use Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class ElectronicPaymentResultTest extends TenantTestCase
{
    public function test_it_sends_only_what_the_page_shows_of_the_property(): void
    {
        $property = $this->makeProperty();
        $payment = $this->makePayment($this->makeInvoice($property));

        $response = $this->getResult($payment)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('payment/Result')
                ->where('property', [
                    'registration_number' => $property->registration_number,
                    'cadastral_code' => $property->cadastral_code,
                ])
                ->where('payment.id', $payment->id)
                ->where('payment.amount', MoneyFactory::toDecimalString($payment->amount))
                ->where('payment.years', [2026])
            );

        $response->assertDontSee('Juan Carlos Perez');
        $response->assertDontSee('12345678');
    }

    /**
     * @param  class-string<Model>  $invoiceClass
     */
    #[DataProvider('invoiceClasses')]
    public function test_the_payment_alone_leads_to_its_property(string $invoiceClass): void
    {
        $this->makeProperty();
        $property = $this->makeProperty();
        $payment = $this->makePayment($this->makeInvoice($property, $invoiceClass));

        $this->getResult($payment)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('property.cadastral_code', $property->cadastral_code));
    }

    public function test_the_address_of_the_payments_already_started_redirects(): void
    {
        $property = $this->makeProperty();
        $payment = $this->makePayment($this->makeInvoice($property));

        $this->get("/predial/{$property->id}/pago/{$payment->id}")
            ->assertRedirect("/pago/{$payment->id}");
    }

    /**
     * @return array<string, array{class-string<Model>}>
     */
    public static function invoiceClasses(): array
    {
        return [
            'invoice' => [Invoice::class],
            'authorized invoice' => [AuthorizedInvoice::class],
        ];
    }

    public function test_a_payment_without_a_document_is_not_found(): void
    {
        $payment = ElectronicPayment::create([
            'amount' => Money::COP(1000000),
            'status' => 'processing',
            'provider' => 'ecollect',
        ]);

        $this->getResult($payment)->assertNotFound();
    }

    public function test_the_result_is_still_shown_when_the_invoice_was_annulled(): void
    {
        $property = $this->makeProperty();
        $invoice = $this->makeInvoice($property);
        $payment = $this->makePayment($invoice);
        $payment->updateStatus(TransactionStatus::EXPIRED);
        $invoice->annul();

        $this->getResult($payment)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('payment.years', [2026]));
    }

    private function getResult(ElectronicPayment $payment): TestResponse
    {
        return $this->get(route('counter.payment.result', $payment, false));
    }

    private function makeProperty(): Property
    {
        return PropertyFactory::new()
            ->hasOwners(1, fn () => [
                'name' => 'Juan Carlos Perez',
                'identification_number' => '12345678',
                'is_main' => true,
                'fiscal_year' => 2026,
            ])
            ->create();
    }

    /**
     * @param  class-string<Model>  $invoiceClass
     */
    private function makeInvoice(Property $property, string $invoiceClass = Invoice::class): Model
    {
        return $invoiceClass::create([
            'property_id' => $property->id,
            'consecutive' => 1,
            'amount' => Money::COP(1000000),
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);
    }

    private function makePayment(Model $invoice): ElectronicPayment
    {
        $payment = ElectronicPayment::fromPayable($invoice, ['currency' => 'COP', 'provider' => 'ecollect']);
        $payment->save();

        return $payment;
    }
}
