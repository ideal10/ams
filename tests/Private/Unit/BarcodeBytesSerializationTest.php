<?php

namespace Tests\Private\Unit;

use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BarcodeBytesSerializationTest extends TestCase
{
    /**
     * @return array<string, array{class-string}>
     */
    public static function barcodeModels(): array
    {
        return [
            'invoice' => [Invoice::class],
            'persuasive invoice' => [PersuasiveInvoice::class],
            'authorized invoice' => [AuthorizedInvoice::class],
        ];
    }

    #[DataProvider('barcodeModels')]
    public function test_raw_barcode_bytes_are_not_serialized(string $model): void
    {
        $invoice = (new $model)->forceFill([
            'barcode_string' => '(415)7701234567890(8020)0000000001',
            'barcode_bytes' => "\xF1415770\x00\xFF\xFE",
        ]);

        $this->assertArrayNotHasKey('barcode_bytes', $invoice->toArray());
        $this->assertSame("\xF1415770\x00\xFF\xFE", $invoice->barcode_bytes);
        $this->assertNotFalse(json_encode($invoice, JSON_THROW_ON_ERROR));
        $this->assertSame('(415)7701234567890(8020)0000000001', $invoice->toArray()['barcode_string']);
    }
}
