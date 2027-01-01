<?php

namespace Tests\Office\Feature;

use App\Services\Spreadsheet\ListingSpreadsheet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use Tests\TenantTestCase;

class ListingSpreadsheetTest extends TenantTestCase
{
    public function test_it_has_the_look_and_the_types_of_the_listings_of_financiero(): void
    {
        // 23:30 on 31 December in Bogotá.
        $this->travelTo('2027-01-01 04:30:00');

        $book = ListingSpreadsheet::build('Documentos', 'Listado maestro', 'Vigentes', [
            ['Código', 12, ListingSpreadsheet::CODE], ['Título', 40], ['Folios', 9, ListingSpreadsheet::NUMBER], ['Aprobado', 12, ListingSpreadsheet::DATE],
        ], [['007', '=1+1', 3, '2026-02-10'], ['008', '', null, 'sin fecha']]);
        $sheet = $book->getActiveSheet();

        $this->assertSame('LISTADO MAESTRO', $sheet->getCell('B3')->getValue());
        $this->assertSame('Vigentes   ·   Generado el 31/12/2026 23:30', $sheet->getCell('B4')->getValue());
        $this->assertSame(['Código', '007', '=1+1', 3, '10/02/2026', 'sin fecha'], [
            $sheet->getCell('A6')->getValue(), $sheet->getCell('A7')->getValue(), $sheet->getCell('B7')->getCalculatedValue(), $sheet->getCell('C7')->getValue(), $sheet->getCell('D7')->getFormattedValue(), $sheet->getCell('D8')->getValue(),
        ]);
        $this->assertSame(['D0FAE5', 'F0FDF4'], [$sheet->getStyle('A6')->getFill()->getStartColor()->getRGB(), $sheet->getStyle('A8')->getFill()->getStartColor()->getRGB()]);
        $this->assertSame(Fill::FILL_NONE, $sheet->getStyle('A7')->getFill()->getFillType());
        $this->assertSame(['A7', 'A6:D8', false], [$sheet->getFreezePane(), $sheet->getAutoFilter()->getRange(), $sheet->getShowGridlines()]);
    }

    public function test_it_prints_the_logo_of_the_entity(): void
    {
        $storage = storage_path();
        $temporary = sys_get_temp_dir().'/'.uniqid('listing-logo-');
        File::ensureDirectoryExists("{$temporary}/app/private");
        File::put("{$temporary}/app/private/logo.png", UploadedFile::fake()->image('logo.png', 80, 80)->getContent());
        app()->useStoragePath($temporary);

        try {
            $drawings = ListingSpreadsheet::build('Hoja', 'Título', '', [['Código', 12], ['Título', 40]], [])->getActiveSheet()->getDrawingCollection();
        } finally {
            app()->useStoragePath($storage);
            File::deleteDirectory($temporary);
        }

        $this->assertCount(1, $drawings);
        $this->assertSame(['A1', 64], [$drawings[0]->getCoordinates(), $drawings[0]->getHeight()]);
    }

    public function test_a_listing_without_records_keeps_its_headings(): void
    {
        $sheet = ListingSpreadsheet::build('Vacío', 'Vacío', '', [['Código', 12], ['Título', 40]], [])->getActiveSheet();

        $this->assertSame('Título', $sheet->getCell('B6')->getValue());
        $this->assertSame(6, $sheet->getHighestDataRow());
    }
}
