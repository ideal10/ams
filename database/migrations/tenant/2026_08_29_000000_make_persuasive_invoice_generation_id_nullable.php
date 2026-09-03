<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_tax_persuasive_invoices', function (Blueprint $table) {
            $table->dropForeign('pt_persuasive_invs_gen_fk');
        });

        Schema::table('property_tax_persuasive_invoices', function (Blueprint $table) {
            $table->ulid('persuasive_invoice_generation_id')->nullable()->change();

            $table->foreign('persuasive_invoice_generation_id', 'pt_persuasive_invs_gen_fk')
                ->references('id')->on('property_tax_persuasive_invoice_generations')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('property_tax_persuasive_invoices', function (Blueprint $table) {
            $table->dropForeign('pt_persuasive_invs_gen_fk');
        });

        Schema::table('property_tax_persuasive_invoices', function (Blueprint $table) {
            $table->ulid('persuasive_invoice_generation_id')->nullable(false)->change();

            $table->foreign('persuasive_invoice_generation_id', 'pt_persuasive_invs_gen_fk')
                ->references('id')->on('property_tax_persuasive_invoice_generations')
                ->cascadeOnDelete();
        });
    }
};
