<?php

use App\Enums\GestionHumana\OperadorPlanilla;
use App\Models\GestionHumana\Operador;
use App\Models\OrganizationUser;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
CREATE TABLE `raw_planillas` (
    `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    `filename` varchar(255) NOT NULL,
    `path` varchar(255) NOT NULL,
    `vigencia` year(4) NOT NULL,
    `mes` int(11) NOT NULL,
    `operador` varchar(255) NOT NULL,
    `user_id` bigint(20) unsigned DEFAULT NULL,
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    `deleted_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
*/

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('raw_planillas', function (Blueprint $table) {
            $table->id();
            $table->string('filename');
            $table->string('path');
            $table->year('vigencia');
            $table->integer('mes');
            $table->string('operador');
            $table->foreignIdFor(User::class)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('raw_planillas');
    }
};
