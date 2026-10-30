<?php

namespace Tests\Private\Feature;

use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Tests\TenantTestCase;

class ConsecutiveNumberingTest extends TenantTestCase
{
    private function invoice(int $consecutive): Invoice
    {
        return Invoice::create([
            'consecutive' => $consecutive,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);
    }

    private function authorizedInvoice(int $consecutive): AuthorizedInvoice
    {
        return AuthorizedInvoice::create([
            'consecutive' => $consecutive,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);
    }

    private function next(string $model, int $floor = 1, array $siblings = []): int
    {
        return DB::transaction(fn () => $model::nextConsecutive($floor, $siblings));
    }

    public function test_first_consecutive_of_an_empty_series_is_one(): void
    {
        $this->assertSame(1, $this->next(Invoice::class));
    }

    public function test_annulled_documents_keep_their_number(): void
    {
        $this->invoice(1);
        $last = $this->invoice(2);
        $last->delete();

        $this->assertSame(3, $this->next(Invoice::class));
    }

    public function test_floor_only_applies_when_it_is_above_the_series(): void
    {
        $this->invoice(5);

        $this->assertSame(6, $this->next(Invoice::class, floor: 3));
        $this->assertSame(100, $this->next(Invoice::class, floor: 100));
    }

    public function test_series_are_independent_per_document_type(): void
    {
        $this->invoice(7);

        $this->assertSame(1, $this->next(PersuasiveInvoice::class));
    }

    public function test_a_consecutive_cannot_be_stored_twice_even_for_an_annulled_document(): void
    {
        $this->invoice(1)->delete();

        $this->expectException(UniqueConstraintViolationException::class);

        $this->invoice(1);
    }

    public function test_invoice_and_authorized_invoice_share_a_series_when_given_as_siblings(): void
    {
        $this->invoice(1);

        $this->assertSame(2, $this->next(AuthorizedInvoice::class, siblings: [Invoice::class]));

        $this->authorizedInvoice(2);

        $this->assertSame(3, $this->next(Invoice::class, siblings: [AuthorizedInvoice::class]));
    }

    public function test_floor_still_applies_above_the_combined_sibling_series(): void
    {
        $this->invoice(5);
        $this->authorizedInvoice(3);

        $this->assertSame(6, $this->next(AuthorizedInvoice::class, floor: 1, siblings: [Invoice::class]));
        $this->assertSame(100, $this->next(AuthorizedInvoice::class, floor: 100, siblings: [Invoice::class]));
    }
}
