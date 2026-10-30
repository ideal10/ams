<?php

namespace Tests\Private\Feature;

use App\Private\Jobs\Treasury\ProcessPropertyDataImport;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyDataImportResult;
use App\Private\Models\Treasury\PropertyType;
use App\Private\Services\Treasury\PropertyDataImport\IgacLineParser;
use App\Private\Services\Treasury\PropertyDataImport\IgacMutationApplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TenantTestCase;

class ProcessPropertyDataImportTest extends TenantTestCase
{
    use RefreshDatabase;

    private function field(string $line, int $start, int $len, string $value): string
    {
        return substr_replace($line, str_pad(substr($value, 0, $len), $len), $start, $len);
    }

    private function r1Line(string $cadastralCode): string
    {
        $line = str_repeat('0', 312);
        $line = $this->field($line, 5, 25, $cadastralCode);
        $line = $this->field($line, 31, 3, '001');
        $line = $this->field($line, 34, 3, '001');
        $line = $this->field($line, 37, 100, 'JUAN PEREZ');
        $line = $this->field($line, 138, 1, 'C');
        $line = $this->field($line, 139, 12, '123456');
        $line = $this->field($line, 151, 100, 'CALLE 1');
        $line = $this->field($line, 252, 1, 'A');
        $line = $this->field($line, 274, 15, '000000010000000');
        $line = $this->field($line, 289, 8, '01012026');

        return $line;
    }

    public function test_processes_r1_file_creating_details_and_properties(): void
    {
        Storage::fake('local');
        PropertyType::create(['name' => 'Urbano', 'code' => '01']);

        $content = $this->r1Line('0100000000010001000000000')."\n"
            .'TOO SHORT'."\n"
            .$this->r1Line('0100000000010002000000000')."\n";

        Storage::put('property-data-imports/test.txt', $content);

        $result = PropertyDataImportResult::create([
            'type' => 'igac_r1',
            'file' => 'property-data-imports/test.txt',
            'filename' => 'test.txt',
        ]);

        (new ProcessPropertyDataImport($result))->handle(new IgacLineParser, app(IgacMutationApplier::class));

        $result->refresh();

        $this->assertEquals('completed_with_errors', $result->status);
        $this->assertNotNull($result->finished_at);
        $this->assertEquals(2, Property::count());
        $this->assertEquals(3, $result->details()->count());
        $this->assertEquals(1, $result->details()->whereNotNull('exception')->count());

        $detail = $result->details()->whereNull('exception')->first();
        $this->assertEquals('0100000000010001000000000', $detail->cadastral_code);
        $this->assertEquals('JUAN PEREZ', $detail->owner_name);
    }

    public function test_file_without_line_errors_is_completed(): void
    {
        Storage::fake('local');
        PropertyType::create(['name' => 'Urbano', 'code' => '01']);

        Storage::put('property-data-imports/clean.txt', $this->r1Line('0100000000010001000000000')."\n");

        $result = PropertyDataImportResult::create([
            'type' => 'igac_r1',
            'file' => 'property-data-imports/clean.txt',
            'filename' => 'clean.txt',
        ]);

        (new ProcessPropertyDataImport($result))->handle(new IgacLineParser, app(IgacMutationApplier::class));

        $this->assertEquals('completed', $result->fresh()->status);
    }

    public function test_marks_failed_on_missing_file(): void
    {
        Storage::fake('local');

        $result = PropertyDataImportResult::create([
            'type' => 'igac_r1',
            'file' => 'property-data-imports/missing.txt',
            'filename' => 'missing.txt',
        ]);

        try {
            (new ProcessPropertyDataImport($result))->handle(new IgacLineParser, app(IgacMutationApplier::class));
            $this->fail('Expected exception for missing file');
        } catch (\Throwable $e) {
            (new ProcessPropertyDataImport($result))->failed($e);
        }

        $this->assertEquals('failed', $result->fresh()->status);
        $this->assertNotNull($result->fresh()->exception);
    }
}
