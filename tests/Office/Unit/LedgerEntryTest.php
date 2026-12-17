<?php

namespace Tests\Office\Unit;

use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Services\Treasury\Ledger\LedgerEntry;
use InvalidArgumentException;
use Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LedgerEntryTest extends TestCase
{
    #[DataProvider('validPeriods')]
    public function test_a_period_from_1_to_12_or_none_is_accepted(?int $period): void
    {
        $this->assertSame($period, $this->entry($period)->period);
    }

    /**
     * @return array<string, array{int|null}>
     */
    public static function validPeriods(): array
    {
        return ['yearly' => [null], 'first' => [1], 'last' => [12]];
    }

    #[DataProvider('invalidPeriods')]
    public function test_any_other_period_is_refused(int $period): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->entry($period);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function invalidPeriods(): array
    {
        return ['zero' => [0], 'negative' => [-1], 'thirteen' => [13]];
    }

    public function test_the_key_tells_apart_codes_that_differ_only_in_case(): void
    {
        $this->assertNotSame($this->entry(1, 'P02')->key(), $this->entry(1, 'p02')->key());
    }

    private function entry(?int $period, ?string $code = null): LedgerEntry
    {
        return new LedgerEntry(LedgerConcept::ICA, Money::COP(0), 2024, conceptCode: $code, period: $period);
    }
}
