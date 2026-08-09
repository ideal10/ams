<?php

namespace Tests\Private\Unit\Support\Money;

use App\Private\Casts\Treasury\MoneyCast;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Money\Money;
use Tests\TestCase;

class MoneyCastTest extends TestCase
{
    private function model(): Model
    {
        return new class extends Model {};
    }

    public function test_get_returns_null_for_null_value(): void
    {
        $cast = new MoneyCast;

        $this->assertNull($cast->get($this->model(), 'amount', null, []));
    }

    public function test_get_parses_decimal_string_into_money(): void
    {
        $cast = new MoneyCast;

        $money = $cast->get($this->model(), 'amount', '1234.56', []);

        $this->assertInstanceOf(Money::class, $money);
        $this->assertSame('123456', $money->getAmount());
    }

    public function test_set_returns_null_for_null_value(): void
    {
        $cast = new MoneyCast;

        $this->assertNull($cast->set($this->model(), 'amount', null, []));
    }

    public function test_set_normalizes_money_instance_to_decimal_string(): void
    {
        $cast = new MoneyCast;

        $money = $cast->get($this->model(), 'amount', '1234.5', []);

        $this->assertSame('1234.50', $cast->set($this->model(), 'amount', $money, []));
    }

    public function test_set_normalizes_numeric_string_to_decimal_string(): void
    {
        $cast = new MoneyCast;

        $this->assertSame('1234.50', $cast->set($this->model(), 'amount', '1234.5', []));
    }

    public function test_set_normalizes_float_to_decimal_string(): void
    {
        $cast = new MoneyCast;

        $this->assertSame('1234.56', $cast->set($this->model(), 'amount', 1234.56, []));
    }

    public function test_set_throws_for_unsupported_value_types(): void
    {
        $cast = new MoneyCast;

        $this->expectException(InvalidArgumentException::class);

        $cast->set($this->model(), 'amount', [], []);
    }

    public function test_serialize_returns_decimal_string_for_a_money_instance(): void
    {
        $cast = new MoneyCast;
        $money = $cast->get($this->model(), 'amount', '1234.5', []);

        $this->assertSame('1234.50', $cast->serialize($this->model(), 'amount', $money, []));
    }

    public function test_serialize_passes_through_non_money_values_unchanged(): void
    {
        $cast = new MoneyCast;

        $this->assertNull($cast->serialize($this->model(), 'amount', null, []));
    }
}
