<?php

namespace Tests\Private\Feature;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TenantTestCase;

/**
 * The legacy paz_y_salvo and prescripcion PDFs predate TreasuryLogoHelper and
 * used to read the logo from a `tenant()->imagen` field that no longer exists
 * on the v0.2 tenant schema, so they always rendered without a logo. They now
 * prefer TreasuryLogoHelper, like the rest of the Treasury PDFs.
 */
class LegacyTenantLogoPdfTest extends TenantTestCase
{
    use RefreshDatabase;

    private function storeLogo(): void
    {
        Storage::disk('local')->putFileAs('private', UploadedFile::fake()->image('logo.png'), 'logo.png');
    }

    public function test_paz_y_salvo_pdf_uses_the_stored_logo(): void
    {
        $this->storeLogo();

        $html = view('pdf.paz_y_salvo', [
            'pazYSalvo' => (object) [
                'id' => 1,
                'ip' => '127.0.0.1',
                'user' => null,
                'created_at' => Carbon::now(),
                'data' => [
                    'hasta' => Carbon::now()->toISOString(),
                    'nombre_propietario' => 'Jane Doe',
                    'documento' => '123',
                    'propietarios' => [],
                    'codigo_catastro' => '001',
                    'area_construida' => 10,
                    'direccion' => 'Calle 1',
                    'hectareas' => 1,
                    'metros_cuadrados' => 100,
                    'valor_avaluo' => 1000,
                    'firma' => (object) ['funcionario' => 'Test Officer', 'titulo' => 'Tesorero'],
                ],
            ],
        ])->render();

        $this->assertStringContainsString('data:image/png;base64,', $html);
    }

    public function test_paz_y_salvo_pdf_renders_without_a_logo_when_none_is_stored(): void
    {
        $html = view('pdf.paz_y_salvo', [
            'pazYSalvo' => (object) [
                'id' => 1,
                'ip' => '127.0.0.1',
                'user' => null,
                'created_at' => Carbon::now(),
                'data' => [
                    'hasta' => Carbon::now()->toISOString(),
                    'nombre_propietario' => 'Jane Doe',
                    'documento' => '123',
                    'propietarios' => [],
                    'codigo_catastro' => '001',
                    'area_construida' => 10,
                    'direccion' => 'Calle 1',
                    'hectareas' => 1,
                    'metros_cuadrados' => 100,
                    'valor_avaluo' => 1000,
                    'firma' => (object) ['funcionario' => 'Test Officer', 'titulo' => 'Tesorero'],
                ],
            ],
        ])->render();

        $this->assertStringNotContainsString('data:image/png;base64,', $html);
    }

    public function test_prescripcion_pdf_uses_the_stored_logo(): void
    {
        $this->storeLogo();

        $html = view('pdf.prescripcion', [
            'prescripcion' => (object) [
                'id' => 1,
                'ip' => '127.0.0.1',
                'resolucion' => 'RES-001',
                'created_at' => Carbon::now(),
                'data' => [
                    'liquidacion' => ['vigencias' => []],
                    'totales' => ['predial' => 0, 'descuentos' => 0, 'liquidacion' => 0],
                    'valor_avaluo' => 0,
                    'area_construida' => 0,
                    'codigo_catastro' => '001',
                    'destino_economico' => '',
                    'direccion' => '',
                    'documento' => '',
                    'hectareas' => 0,
                    'metros_cuadrados' => 0,
                    'nombre_propietario' => '',
                    'orden' => '',
                    'predio_tipo' => '',
                    'total' => 0,
                ],
            ],
        ])->render();

        $this->assertStringContainsString('data:image/png;base64,', $html);
    }
}
