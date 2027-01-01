<?php

namespace Tests\Admin\Unit;

use App\Services\Identity\DocumentNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DocumentNumberTest extends TestCase
{
    /**
     * @return array<string, array{?string, ?string}>
     */
    public static function numbers(): array
    {
        return [
            'plain' => ['52123456', '52123456'],
            'points and outer spaces' => [' 52.123.456 ', '52123456'],
            'spaces' => ['52 123 456', '52123456'],
            'no-break spaces' => ["52\u{A0}123\u{A0}456-1", '52123456'],
            'commas' => ['52,123,456', '52123456'],
            'leading zeros' => ['0052123456', '52123456'],
            'verification digit' => ['52123456-1', '52123456'],
            'verification digit with points and spaces' => ['52.123.456 - 1', '52123456'],
            'NIT' => ['900.633.164-3', '900633164'],
            'a digit that may be a verification digit is kept' => ['521234561', '521234561'],
            'too few digits before the hyphen' => ['12345-6', '123456'],
            'letters' => ['ab 123-456', 'AB123456'],
            'capitals' => ['AB123456', 'AB123456'],
            'missing' => [null, null],
            'empty' => ['', null],
            'zero' => ['0', null],
            'short' => ['123', null],
            'one repeated digit' => ['111111', null],
            'not a number' => ['N/A', null],
        ];
    }

    #[DataProvider('numbers')]
    public function test_it_gives_one_form_to_every_way_of_writing_a_number(?string $written, ?string $number): void
    {
        $this->assertSame($number, DocumentNumber::normalize($written));
    }
}
