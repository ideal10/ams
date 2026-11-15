<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tenant's property tax document settings, a single row: who signs and
 * which statute articles property tax documents cite, and the bank barcode
 * prefix and entity code printed on invoices. AMS owns them; they used to be
 * read from Financiero (`tesoparametros.nombreteso`, `configbasica.art_predial`
 * / `art_notificacion`, `firmaspdf_det` idfirmas 8, `codigosbarras` tipo 01) and
 * are imported once with `property-tax:import-financiero-settings`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_tax_document_settings', function (Blueprint $table) {
            $table->id();
            $table->string('treasurer_name')->nullable();
            $table->string('clearance_signer_name')->nullable();
            $table->string('clearance_signer_title')->nullable();
            $table->string('property_tax_article')->nullable();
            $table->string('notification_article')->nullable();
            $table->string('barcode_prefix')->nullable();
            $table->string('barcode_code')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_tax_document_settings');
    }
};
