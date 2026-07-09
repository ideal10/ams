<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_tax_invoices', function (Blueprint $table) {
            $table->dropForeign('pt_invoices_mass_inv_gen_fk');
            $table->dropColumn('mass_invoice_generation_id');
        });
    }

    public function down(): void
    {
        Schema::table('property_tax_invoices', function (Blueprint $table) {
            $table->ulid('mass_invoice_generation_id')->nullable();
            $table->foreign('mass_invoice_generation_id', 'pt_invoices_mass_inv_gen_fk')
                ->references('id')->on('property_tax_persuasive_invoice_generations')
                ->nullOnDelete();
        });
    }
};
