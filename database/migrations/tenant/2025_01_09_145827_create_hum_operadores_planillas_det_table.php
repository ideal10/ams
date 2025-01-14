<?php

use App\Models\GestionHumana\RawPlanilla;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
CREATE TABLE `hum_operadores_planillas_det` (
    `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    `raw_planilla_id` bigint(20) unsigned NOT NULL,
    `documento` varchar(255) NOT NULL,
    `dia_inicio` int(11) NOT NULL,
    `dia_fin` int(11) NOT NULL,
    `dias` int(11) NOT NULL,
    `vacaciones` tinyint(1) NOT NULL,
    `incapacidad` tinyint(1) NOT NULL,
    `ibc` double(32,2) NOT NULL,
    `arl` double(32,2) NOT NULL,
    `ibc_arl` double(32,2) NOT NULL,
    `pension_empleado` double(32,2) NOT NULL,
    `pension_empresa` double(32,2) NOT NULL,
    `pension_total` double(32,2) NOT NULL,
    `fondo_solidaridad` double(32,2) NOT NULL,
    `salud_empleado` double(32,2) NOT NULL,
    `salud_empresa` double(32,2) NOT NULL,
    `salud_total` double(32,2) NOT NULL,
    `ibc_parafiscales` double(32,2) NOT NULL,
    `cajacf` double(32,2) NOT NULL,
    `sena` double(32,2) NOT NULL,
    `icbf` double(32,2) NOT NULL,
    `instecnicos` double(32,2) NOT NULL,
    `esap` double(32,2) NOT NULL
    PRIMARY KEY (`id`),
    KEY `hum_operadores_planillas_det_raw_planillas_id_foreign` (`raw_planillas_id`),
    CONSTRAINT `hum_operadores_planillas_det_raw_planillas_id_foreign` FOREIGN KEY (`raw_planillas_id`) REFERENCES `raw_planillas` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
*/

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('hum_operadores_planillas_det', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(RawPlanilla::class)->constrained();
            $table->string('documento');
            $table->integer('dia_inicio')->nullable();
            $table->integer('dia_fin')->nullable();
            $table->integer('dias');
            $table->boolean('vacaciones');
            $table->boolean('incapacidad');
            $table->double('ibc', 32, 2);
            $table->double('arl', 32, 2);
            $table->double('ibc_arl', 32, 2);
            $table->double('pension_empleado', 32, 2);
            $table->double('pension_empresa', 32, 2);
            $table->double('pension_total', 32, 2);
            $table->double('fondo_solidaridad', 32, 2);
            $table->double('salud_empleado', 32, 2);
            $table->double('salud_empresa', 32, 2);
            $table->double('salud_total', 32, 2);
            $table->double('ibc_parafiscales', 32, 2);
            $table->double('cajacf', 32, 2);
            $table->double('sena', 32, 2);
            $table->double('icbf', 32, 2);
            $table->double('instecnicos', 32, 2);
            $table->double('esap', 32, 2);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hum_operadores_planillas_det');
    }
};
