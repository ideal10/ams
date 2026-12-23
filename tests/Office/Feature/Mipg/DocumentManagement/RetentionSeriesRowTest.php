<?php

namespace Tests\Office\Feature\Mipg\DocumentManagement;

use App\Office\Exceptions\Mipg\DocumentManagement\DocumentManagementException;
use App\Office\Services\Mipg\DocumentManagement\RetentionScheduleTemplate;
use App\Office\Services\Mipg\DocumentManagement\RetentionSeriesRow;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Office\Feature\Mipg\DocumentManagement\Concerns\BuildsArchive;
use Tests\TestCase;

class RetentionSeriesRowTest extends TestCase
{
    use BuildsArchive;

    public function test_a_series_reads_its_codes_and_drops_empty_and_repeated_types(): void
    {
        $row = RetentionSeriesRow::fromInput(self::seriesRow(['document_types' => [' Contrato ', '', 'Contrato', "Acta  de\ninicio"], 'disposition' => 'ct', 'support' => 'Electrónico']));

        $this->assertSame('110-05.01', $row->fullCode());
        $this->assertSame(['Contrato', 'Acta de inicio'], $row->documentTypes);
        $this->assertSame(['CT', 'electronic'], [$row->disposition->value, $row->support->value]);
    }

    public function test_the_office_code_defaults_to_the_dependency(): void
    {
        $this->assertSame('2-05', RetentionSeriesRow::fromInput(self::seriesRow(['office_code' => '', 'subseries_code' => '', 'subseries_name' => '']))->fullCode());
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    #[DataProvider('invalidRows')]
    public function test_a_wrong_row_is_refused_by_its_number(array $rows, string $message): void
    {
        $this->expectException(DocumentManagementException::class);
        $this->expectExceptionMessage($message);

        RetentionSeriesRow::list($rows);
    }

    /**
     * @return array<string, array{list<array<string, mixed>>, string}>
     */
    public static function invalidRows(): array
    {
        return [
            'no dependency' => [[self::seriesRow(['dependency_code' => ''])], 'Serie 1: falta la dependencia.'],
            'subseries without a name' => [[self::seriesRow(['subseries_name' => ''])], 'Serie 1: la subserie necesita código y nombre.'],
            'half years' => [[self::seriesRow(['management_years' => '1.5'])], 'Serie 1: los años en archivo de gestión'],
            'empty years' => [[self::seriesRow(['central_years' => ''])], 'Serie 1: los años en archivo central'],
            'too many years' => [[self::seriesRow(['central_years' => 101])], 'Serie 1: los años en archivo central'],
            'unknown disposition' => [[self::seriesRow(['disposition' => 'M'])], 'Serie 1: la disposición final'],
            'unknown support' => [[self::seriesRow(['support' => 'otro'])], 'Serie 1: el soporte'],
            'odd code' => [[self::seriesRow(['series_code' => '0/5'])], 'Serie 1: el código de la serie'],
            'repeated' => [[self::seriesRow(), self::seriesRow(['series_name' => 'OTRA'])], 'Serie 2: el código 110-05.01 está repetido'],
            'two offices' => [[self::seriesRow(), self::seriesRow(['series_code' => '06', 'office_code' => '120'])], 'Serie 2: la dependencia 2 tiene dos códigos de oficina'],
        ];
    }

    public function test_an_exported_template_loads_back_the_same_series(): void
    {
        $rows = [self::seriesRow(), self::seriesRow(['series_code' => '10', 'subseries_code' => '', 'subseries_name' => '', 'management_years' => 0])];
        $spreadsheet = RetentionScheduleTemplate::build([['code' => 2, 'name' => 'HACIENDA']], $rows);

        $this->assertEquals(['series' => array_map(RetentionSeriesRow::fromInput(...), $rows), 'errors' => []], RetentionScheduleTemplate::read($spreadsheet, [2]));
    }

    public function test_the_template_names_every_wrong_row_and_loads_none(): void
    {
        $spreadsheet = RetentionScheduleTemplate::build([], [self::seriesRow(), self::seriesRow(), self::seriesRow(['dependency_code' => 9])]);

        $this->assertSame(
            ['series' => [], 'errors' => ['Fila 5: el código 110-05.01 está repetido en la dependencia.', 'Fila 6: la dependencia 9 no existe.']],
            RetentionScheduleTemplate::read($spreadsheet, [2]),
        );
    }

    public function test_a_blank_template_says_it_has_no_series(): void
    {
        $this->assertSame(['La primera hoja no tiene series desde la fila 4.'], RetentionScheduleTemplate::read(RetentionScheduleTemplate::build([]), [2])['errors']);
    }
}
