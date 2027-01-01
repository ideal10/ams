<?php

namespace Tests\Bridge\Support;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Enums\Treasury\PropertyTax\ExemptionKind;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Services\Financiero\PropertyTax\YearAmounts;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Illuminate\Database\Eloquent\Model;
use Money\Money;
use Tests\Office\Feature\Concerns\GeneratesAssessments;

/**
 * Documents of AMS with made-up years, whose cents are rounded as the ones of
 * the application are, saved and told to Financiero as their screens do.
 */
trait MakesDocuments
{
    use GeneratesAssessments;

    private int $properties = 0;

    protected function invoice(int $consecutive = 7, ?Money $charge = null): Invoice
    {
        return $this->issued(Invoice::class, $consecutive, $charge);
    }

    protected function authorizedInvoice(int $consecutive = 8, ?Money $charge = null): AuthorizedInvoice
    {
        return $this->issued(AuthorizedInvoice::class, $consecutive, $charge);
    }

    /**
     * @param  list<int>  $installments  how much of the total each one is, in percent
     */
    protected function agreement(array $installments = [40, 60], int $consecutive = 3): Agreement
    {
        $property = $this->property();
        $assessments = $this->payableAssessments($property);
        $yearAmounts = app(YearAmounts::class)->allocate($assessments);
        $total = YearAmounts::total($yearAmounts);

        $agreement = Agreement::create([
            'property_id' => $property->id,
            'consecutive' => $consecutive,
            'total_amount' => $total,
            'years' => array_column($yearAmounts, 'fiscal_year'),
            'agreed_at' => now(),
            'year_amounts' => $yearAmounts,
        ]);
        $agreement->assessments()->attach(array_column($assessments, 'id'));

        $pesos = intdiv((int) $total->getAmount(), 100);
        $left = $pesos;

        foreach ($installments as $index => $percent) {
            $amount = $index === array_key_last($installments) ? $left : intdiv($pesos * $percent, 100);
            $left -= $amount;
            $agreement->installments()->create(['number' => $index + 1, 'due_date' => now()->addMonths($index + 1), 'amount' => $amount]);
        }

        return $agreement->refresh();
    }

    protected function forgiveness(int $consecutive = 5): Forgiveness
    {
        return $this->settled(fn (array $attributes): Forgiveness => Forgiveness::create(['consecutive' => $consecutive, ...$attributes]));
    }

    protected function exemption(ExemptionKind $kind, int $consecutive = 5): Exemption
    {
        return $this->settled(fn (array $attributes): Exemption => Exemption::create(['consecutive' => $consecutive, 'kind' => $kind, ...array_diff_key($attributes, ['years' => true])]));
    }

    /**
     * An online payment of the document that the gateway approved.
     */
    protected function payOnline(Invoice|AuthorizedInvoice $invoice): ElectronicPayment
    {
        $payment = ElectronicPayment::fromPayable($invoice, ['provider' => 'wompi', 'currency' => 'COP']);
        $payment->save();
        $payment->updateStatus(TransactionStatus::SUCCEEDED);

        return $payment;
    }

    private function property(): Property
    {
        return PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2000, 'identification_number' => '900123', 'name' => 'Ana Pérez', 'order' => '001', 'is_main' => true])
            ->create(['cadastral_code' => sprintf('01000001%07d', ++$this->properties)]);
    }

    /**
     * Years that owe at least a peso each: what owes nothing is not invoiced.
     */
    private function payableAssessments(Property $property): array
    {
        do {
            $years = array_values(array_filter($this->randomYears(5), fn (array $year): bool => $this->centsOf($this->totalOf($year)) >= 100));
        } while (count($years) < 2);

        return $this->saveAssessmentsOf($property, $years);
    }

    /**
     * @template T of Invoice|AuthorizedInvoice
     *
     * @param  class-string<T>  $model
     * @return T
     */
    private function issued(string $model, int $consecutive, ?Money $charge): Model
    {
        $property = $this->property();
        $assessments = $this->payableAssessments($property);
        $yearAmounts = app(YearAmounts::class)->allocate($assessments, $charge);

        $invoice = $model::create([
            'property_id' => $property->id,
            'consecutive' => $consecutive,
            'amount' => YearAmounts::total($yearAmounts),
            'administrative_charge' => $charge,
            'years' => array_column($yearAmounts, 'fiscal_year'),
            'due_date' => now()->addMonth(),
            'year_amounts' => $yearAmounts,
        ]);
        $invoice->assessments()->attach(array_column($assessments, 'id'));
        app(FinancieroPostingRecorder::class)->sync($invoice);

        return $invoice;
    }

    /**
     * @template T of Forgiveness|Exemption
     *
     * @param  callable(array<string, mixed>): T  $create
     * @return T
     */
    private function settled(callable $create): Model
    {
        $property = $this->property();
        $assessments = $this->payableAssessments($property);
        $yearAmounts = app(YearAmounts::class)->allocate($assessments);

        $document = $create([
            'property_id' => $property->id,
            'years' => array_column($yearAmounts, 'fiscal_year'),
            'amount' => YearAmounts::total($yearAmounts),
            'year_amounts' => $yearAmounts,
            'created_by' => $this->user->id,
        ]);
        $document->assessments()->attach(array_column($assessments, 'id'));
        app(FinancieroPostingRecorder::class)->queue($document, FinancieroPostingOperation::VOUCHER);

        return $document;
    }
}
