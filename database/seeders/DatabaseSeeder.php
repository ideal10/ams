<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        \App\Organization\Models\Tesoreria\UnidadMonetaria::create([
            'nombre' => 'UVT'
        ]);

        \App\Organization\Models\Tesoreria\UnidadMonetaria::create([
            'nombre' => 'SMMLV'
        ]);

        $unidad = \App\Organization\Models\Tesoreria\UnidadMonetaria::create([
            'nombre' => 'Unidad'
        ]);

        for ($i = 1970; $i <= now()->year; $i++) {
            \App\Organization\Models\Tesoreria\VigenciaUnidadMonetaria::create([
                'vigencia' => $i,
                'unidad_monetaria_id' => $unidad->id,
                'valor' => 1
            ]);
        }

        \App\Organization\Models\Tesoreria\PredioTipo::create([
            'nombre' => 'Rural',
            'codigo' => '00'
        ]);

        \App\Organization\Models\Tesoreria\PredioTipo::create([
            'nombre' => 'Urbano',
            'codigo' => '01'
        ]);

        for ($i = 1; $i <= 6; $i++) {
            \App\Organization\Models\Tesoreria\PredioEstrato::create([
                'estrato' => $i
            ]);
        }

        if (Storage::disk('data')->exists('interes.json')) {
            foreach(json_decode(Storage::disk('data')->get('interes.json'))->interes as $interes) {
                \App\Organization\Models\Tesoreria\Interes::create([
                    'vigencia' => $interes->vigencia,
                    'mes' => $interes->mes,
                    'moratorio' => $interes->moratorio,
                    'corriente' => $interes->corriente
                ]);
            }
        }
    }
}
