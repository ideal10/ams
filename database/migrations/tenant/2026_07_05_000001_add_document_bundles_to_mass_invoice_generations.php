<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Support both the legacy table name (pre-rename) and the current name
        // (post-rename), since some tenant databases had the rename migration
        // run without this migration having been applied first.
        $table = Schema::hasTable('property_tax_mass_invoice_generations')
            ? 'property_tax_mass_invoice_generations'
            : 'property_tax_persuasive_invoice_generations';

        Schema::table($table, function (Blueprint $table) {
            $table->string('bundle_state')->nullable();
            $table->string('pdf_bundle_path')->nullable();
            $table->string('zip_bundle_path')->nullable();
        });
    }

    public function down(): void
    {
        $table = Schema::hasTable('property_tax_mass_invoice_generations')
            ? 'property_tax_mass_invoice_generations'
            : 'property_tax_persuasive_invoice_generations';

        Schema::table($table, function (Blueprint $table) {
            $table->dropColumn(['bundle_state', 'pdf_bundle_path', 'zip_bundle_path']);
        });
    }
};
