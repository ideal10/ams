<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ICA withholding returns and the SIMPLE regime: the rows of a withholding
 * or self-withholding return (who was withheld from, base, rate, amount),
 * and the ICA DIAN transfers for taxpayers in the SIMPLE regime. Additive:
 * nothing reads or writes them while the `ica-tax` feature is off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ica_tax_withholding_details', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('declaration_id')->constrained('ica_tax_declarations')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignUlid('party_id')->nullable()->constrained('parties')->cascadeOnUpdate()->nullOnDelete();
            $table->string('identification');
            $table->string('name');
            $table->decimal('base', 20, 2)->nullable();
            $table->decimal('rate_per_mil', 8, 3)->nullable();
            $table->decimal('amount', 20, 2);
            $table->timestamps();

            $table->index('identification');
        });

        Schema::create('ica_tax_simple_regime_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('taxpayer_id')->nullable()->constrained('ica_tax_taxpayers')->cascadeOnUpdate()->nullOnDelete();
            $table->string('identification');
            $table->string('name')->nullable();
            $table->unsignedSmallInteger('fiscal_year');
            $table->unsignedTinyInteger('period')->nullable();
            $table->decimal('ica_amount', 20, 2)->default(0);
            $table->decimal('signs_amount', 20, 2)->default(0);
            $table->decimal('fire_department_amount', 20, 2)->default(0);
            $table->decimal('total', 20, 2);
            $table->date('transferred_on');
            $table->string('dian_reference');
            $table->foreignUlid('created_by')->nullable()->constrained('office_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps();

            $table->unique(['identification', 'fiscal_year', 'period', 'dian_reference'], 'ica_tax_simple_transfers_unique');
            $table->index(['fiscal_year', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ica_tax_simple_regime_transfers');
        Schema::dropIfExists('ica_tax_withholding_details');
    }
};
