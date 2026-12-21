<?php

namespace Tests\Office\Unit;

use App\Office\Models\EntitySetting;
use App\Services\Pdf\DocumentDate;
use App\Services\Pdf\DocumentIssuer;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DocumentIssuerTest extends TestCase
{
    public function test_it_reads_the_issuer_from_the_entity_settings(): void
    {
        $issuer = DocumentIssuer::fromSettings(' Municipio de Prueba ', (new EntitySetting)->forceFill([
            'identification_number' => '892000501-4',
            'entity' => 'Secretaría de Hacienda',
            'address' => 'Carrera 6 No. 5-40',
            'phone_number' => '678 1234',
            'email' => 'hacienda@example.gov.co',
            'website' => 'www.example.gov.co',
        ]));

        $this->assertSame('Municipio de Prueba', $issuer->name);
        $this->assertSame('892000501-4', $issuer->taxId);
        $this->assertSame('Secretaría de Hacienda', $issuer->entity);
        $this->assertSame([
            'Dirección: Carrera 6 No. 5-40',
            'Teléfono: 678 1234',
            'Email: hacienda@example.gov.co',
            'Página web: www.example.gov.co',
        ], $issuer->contactLines());
    }

    public function test_contact_lines_skip_empty_details(): void
    {
        $issuer = DocumentIssuer::fromSettings('Municipio de Prueba', (new EntitySetting)->forceFill([
            'identification_number' => '1',
            'address' => '',
            'phone_number' => null,
            'email' => 'hacienda@example.gov.co',
        ]));

        $this->assertSame(['Email: hacienda@example.gov.co'], $issuer->contactLines());
    }

    public function test_document_dates_print_in_the_users_timezone(): void
    {
        $lateEvening = Carbon::parse('2026-12-31 23:30:00', 'America/Bogota')->utc();

        $this->assertSame('31/12/2026', DocumentDate::format($lateEvening));
        $this->assertSame('31 de diciembre de 2026', DocumentDate::long($lateEvening));
        $this->assertSame('', DocumentDate::format(null));
    }

    public function test_calendar_dates_print_as_stored(): void
    {
        $dueDate = Carbon::parse('2026-09-15', 'UTC');

        $this->assertSame('15/09/2026', DocumentDate::day($dueDate));
        $this->assertSame('14/09/2026', DocumentDate::format($dueDate));
        $this->assertSame('', DocumentDate::day(null));
    }
}
