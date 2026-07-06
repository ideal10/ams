<?php

namespace Tests\Private\Unit;

use App\Private\Services\Treasury\PropertyDataImport\IgacLineParser;
use Tests\TestCase;

class IgacLineParserTest extends TestCase
{
    /** Overwrite $value into $line at fixed-width [$start, $len], left-aligned space-padded. */
    private function field(string $line, int $start, int $len, string $value): string
    {
        return substr_replace($line, str_pad(substr($value, 0, $len), $len), $start, $len);
    }

    private function r1Line(): string
    {
        $line = str_repeat('0', 312);
        $line = $this->field($line, 5, 25, '0100000000010001000000000');
        $line = $this->field($line, 31, 3, '001');   // order
        $line = $this->field($line, 34, 3, '002');   // total
        $line = $this->field($line, 37, 100, 'PEREZ JUAN');
        $line = $this->field($line, 138, 1, 'C');    // document type
        $line = $this->field($line, 139, 12, '123456');
        $line = $this->field($line, 151, 100, 'CALLE 1 # 2-3');
        $line = $this->field($line, 252, 1, 'A');    // economic destination
        $line = $this->field($line, 253, 11, '00000000002'); // hectares
        $line = $this->field($line, 264, 4, '0500'); // square meters
        $line = $this->field($line, 268, 6, '000120'); // built area
        $line = $this->field($line, 274, 15, '000000010000000'); // appraisal
        $line = $this->field($line, 289, 8, '01012026'); // date dmY

        return $line;
    }

    public function test_parses_r1_line(): void
    {
        $data = (new IgacLineParser)->parseR1($this->r1Line());

        $this->assertEquals('0100000000010001000000000', $data->cadastral_code);
        $this->assertEquals('01', $data->property_type_code);
        $this->assertEquals(1, $data->owner_order);
        $this->assertEquals(2, $data->owner_total);
        $this->assertEquals('PEREZ JUAN', $data->owner_name);
        $this->assertEquals('C', $data->document_type);
        $this->assertEquals('123456', $data->document);
        $this->assertEquals('CALLE 1 # 2-3', $data->address);
        $this->assertEquals('A', $data->economic_destination_code);
        $this->assertEquals(2.0, $data->hectares);
        $this->assertEquals(500.0, $data->square_meters);
        $this->assertEquals(120.0, $data->built_area);
        $this->assertEquals(10000000.0, $data->appraisal_value);
        $this->assertEquals(2026, $data->date->year);
    }

    public function test_parses_r2_line(): void
    {
        $line = str_repeat('0', 312);
        $line = $this->field($line, 5, 25, '0100000000010001000000000');
        $line = $this->field($line, 34, 3, '001');
        $line = $this->field($line, 171, 1, '3');

        $data = (new IgacLineParser)->parseR2($line);

        $this->assertEquals('0100000000010001000000000', $data->cadastral_code);
        $this->assertEquals(3, $data->stratum);
    }

    public function test_parses_res_line_with_inscribe_payload(): void
    {
        $line = str_repeat('0', 410);
        $line = $this->field($line, 5, 13, 'RES-001');
        $line = $this->field($line, 36, 25, '0100000000010001000000000');
        $line = $this->field($line, 61, 1, 'I');
        $line = $this->field($line, 62, 1, '1');   // record type 1 carries full payload
        $line = $this->field($line, 63, 3, '001');
        $line = $this->field($line, 66, 3, '001');
        $line = $this->field($line, 69, 100, 'MARIA LOPEZ');
        $line = $this->field($line, 170, 1, 'C');
        $line = $this->field($line, 171, 12, '999888');
        $line = $this->field($line, 183, 100, 'CARRERA 9 # 8-7');
        $line = $this->field($line, 284, 1, 'B');
        $line = $this->field($line, 285, 11, '00000000000');
        $line = $this->field($line, 296, 4, '0250');
        $line = $this->field($line, 300, 6, '000080');
        $line = $this->field($line, 306, 15, '000000005000000');
        $line = $this->field($line, 321, 8, '15062026');

        $data = (new IgacLineParser)->parseRes($line);

        $this->assertTrue($data->inscribes);
        $this->assertFalse($data->cancels);
        $this->assertEquals('0100000000010001000000000', $data->cadastral_code);
        $this->assertNotNull($data->payload);
        $this->assertEquals('MARIA LOPEZ', $data->payload->owner_name);
        $this->assertEquals(5000000.0, $data->payload->appraisal_value);
    }

    public function test_parses_res_cancel_line_without_payload(): void
    {
        $line = str_repeat('0', 410);
        $line = $this->field($line, 36, 25, '0100000000010001000000000');
        $line = $this->field($line, 61, 1, 'C');
        $line = $this->field($line, 62, 1, '1');
        $line = $this->field($line, 321, 8, '15062026');

        $data = (new IgacLineParser)->parseRes($line);

        $this->assertTrue($data->cancels);
        $this->assertEquals(2026, $data->date->year);
    }
}
