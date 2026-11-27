<?php

namespace Tests\Private\Unit\Casts;

use App\Private\Casts\Treasury\MoneyCast;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Database\Eloquent\Model;
use Tests\TestCase;

class MoneyCastWholeUnitSerializationTest extends TestCase
{
    public function test_serialization_keeps_the_decimals_by_default(): void
    {
        $this->assertSame('1234.50', $this->serialize('1234.50'));
    }

    public function test_serialization_rounds_up_to_whole_units_inside_the_callback(): void
    {
        $this->assertSame('1235', MoneyCast::withWholeUnitSerialization(fn () => $this->serialize('1234.01')));
        $this->assertSame('1234', MoneyCast::withWholeUnitSerialization(fn () => $this->serialize('1234.00')));
    }

    public function test_serialization_goes_back_to_decimals_after_the_callback_even_when_it_throws(): void
    {
        try {
            MoneyCast::withWholeUnitSerialization(fn () => throw new \RuntimeException);
        } catch (\RuntimeException) {
        }

        $this->assertSame('1234.50', $this->serialize('1234.50'));
    }

    public function test_null_values_are_left_alone(): void
    {
        $this->assertNull(MoneyCast::withWholeUnitSerialization(fn () => (new MoneyCast)->serialize(new class extends Model {}, 'amount', null, [])));
    }

    private function serialize(string $amount): ?string
    {
        return (new MoneyCast)->serialize(new class extends Model {}, 'amount', MoneyFactory::fromDecimalString($amount), []);
    }
}
