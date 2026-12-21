<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Industry and commerce tax (ICA), owned by AMS: the rules each entity
 * configures (activities, concepts, calendar, discounts, sanctions), the
 * taxpayer registry (RIT) and the declarations with their form lines, and the
 * payment slips. Additive: with the `ica-tax` feature off nothing reads or
 * writes these tables, and ICA keeps living in Financiero as before.
 *
 * Money is stored as decimal(20, 2); rates per mil (activities) or as a rate
 * over a divisor (concepts), so 15 % is 15 / 100 and 7 per mil is 7 / 1000.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ica_tax_year_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('fiscal_year')->unique();
            $table->boolean('round_activity_tax')->default(false);
            $table->string('interest_mode');
            $table->unsignedTinyInteger('max_installments')->default(1);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('ica_tax_economic_activities', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('name');
            $table->string('activity_type');
            $table->string('section_code')->nullable();
            $table->string('division_code')->nullable();
            $table->string('group_code')->nullable();
            $table->string('ciiu_version')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['code', 'ciiu_version']);
        });

        Schema::create('ica_tax_economic_activity_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('economic_activity_id')->constrained('ica_tax_economic_activities')->cascadeOnUpdate()->cascadeOnDelete();
            $table->unsignedSmallInteger('valid_from_year');
            $table->unsignedSmallInteger('valid_to_year')->nullable();
            $table->decimal('rate_per_mil', 8, 3);
            $table->timestamps();

            $table->index(['economic_activity_id', 'valid_from_year'], 'ica_tax_activity_rates_activity_year_index');
        });

        Schema::create('ica_tax_concepts', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->unsignedTinyInteger('form_line');
            $table->string('base');
            $table->string('rounding');
            $table->boolean('applies_discount')->default(false);
            $table->boolean('applies_interest')->default(false);
            $table->string('financiero_code')->nullable();
            $table->string('discount_financiero_code')->nullable();
            $table->string('interest_financiero_code')->nullable();
            $table->timestamp('financiero_account_confirmed_at')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        Schema::create('ica_tax_concept_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('concept_id')->constrained('ica_tax_concepts')->cascadeOnUpdate()->cascadeOnDelete();
            $table->unsignedSmallInteger('valid_from_year');
            $table->unsignedSmallInteger('valid_to_year')->nullable();
            $table->decimal('rate', 12, 4);
            $table->unsignedInteger('divisor')->default(100);
            $table->decimal('minimum_amount', 20, 2)->nullable();
            $table->boolean('minimum_without_base')->default(true);
            $table->decimal('maximum_amount', 20, 2)->nullable();
            $table->json('filters')->nullable();
            $table->string('statute_reference')->nullable();
            $table->unsignedSmallInteger('priority')->default(0);
            $table->timestamps();

            $table->index(['concept_id', 'valid_from_year']);
        });

        Schema::create('ica_tax_due_dates', function (Blueprint $table) {
            $table->id();
            $table->string('form_type');
            $table->unsignedSmallInteger('fiscal_year');
            $table->unsignedTinyInteger('period')->nullable();
            $table->unsignedTinyInteger('last_digit_from')->nullable();
            $table->unsignedTinyInteger('last_digit_to')->nullable();
            $table->date('due_on');
            $table->timestamps();

            $table->index(['form_type', 'fiscal_year', 'period']);
        });

        Schema::create('ica_tax_discounts', function (Blueprint $table) {
            $table->id();
            $table->string('form_type');
            $table->unsignedSmallInteger('fiscal_year');
            $table->date('paid_until');
            $table->decimal('percentage', 5, 2);
            $table->string('statute_reference')->nullable();
            $table->timestamps();

            $table->index(['form_type', 'fiscal_year', 'paid_until']);
        });

        Schema::create('ica_tax_sanction_rules', function (Blueprint $table) {
            $table->id();
            $table->string('kind');
            $table->string('name');
            $table->unsignedSmallInteger('valid_from_year');
            $table->unsignedSmallInteger('valid_to_year')->nullable();
            $table->string('base');
            $table->decimal('rate', 8, 4);
            $table->boolean('per_month')->default(false);
            $table->decimal('maximum_rate', 8, 4)->nullable();
            $table->foreignId('fiscal_unit_id')->nullable()->constrained('fiscal_units')->cascadeOnUpdate()->nullOnDelete();
            $table->decimal('minimum_fiscal_units', 12, 2)->nullable();
            $table->string('financiero_code')->nullable();
            $table->string('statute_reference')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('ica_tax_taxpayers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('party_id')->unique()->constrained('parties')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('registration_number')->nullable()->unique();
            $table->string('commercial_name')->nullable();
            $table->string('regime');
            $table->string('status');
            $table->boolean('is_withholding_agent')->default(false);
            $table->boolean('is_self_withholder')->default(false);
            $table->boolean('is_large_taxpayer')->default(false);
            $table->date('registered_on');
            $table->date('cancelled_on')->nullable();
            $table->string('legacy_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('ica_tax_taxpayer_representatives', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('taxpayer_id')->constrained('ica_tax_taxpayers')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignUlid('party_id')->constrained('parties')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('role');
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->timestamps();
        });

        Schema::create('ica_tax_establishments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('taxpayer_id')->constrained('ica_tax_taxpayers')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('mercantile_registration')->nullable();
            $table->unsignedInteger('employees')->nullable();
            $table->decimal('assets', 20, 2)->nullable();
            $table->boolean('has_signs')->default(false);
            $table->boolean('is_main')->default(false);
            $table->date('opened_on')->nullable();
            $table->date('closed_on')->nullable();
            $table->string('legacy_id')->nullable();
            $table->timestamps();
        });

        Schema::create('ica_tax_establishment_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('establishment_id')->constrained('ica_tax_establishments')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('economic_activity_id')->constrained('ica_tax_economic_activities')->cascadeOnUpdate()->restrictOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->timestamps();
        });

        Schema::create('ica_tax_declarations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('taxpayer_id')->constrained('ica_tax_taxpayers')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('form_type');
            $table->unsignedSmallInteger('fiscal_year');
            $table->unsignedTinyInteger('period')->nullable();
            $table->unsignedBigInteger('number')->nullable()->unique();
            $table->unsignedSmallInteger('version')->default(1);
            $table->foreignUlid('replaces_id')->nullable()->constrained('ica_tax_declarations')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('status');
            $table->string('calculation_mode');
            $table->string('interest_mode');
            $table->string('activity_type');
            $table->unsignedTinyInteger('installments')->default(1);
            $table->date('due_on')->nullable();
            $table->date('filed_on')->nullable();
            $table->timestamp('filed_at')->nullable();
            $table->foreignUlid('filed_by')->nullable()->constrained('office_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignUlid('voided_by')->nullable()->constrained('office_users')->cascadeOnUpdate()->nullOnDelete();
            $table->text('void_reason')->nullable();
            $table->string('taxpayer_identification');
            $table->string('taxpayer_name');
            $table->decimal('tax_due', 20, 2)->default(0);
            $table->decimal('balance_due', 20, 2)->default(0);
            $table->decimal('favor_balance', 20, 2)->default(0);
            $table->decimal('total_payable', 20, 2)->default(0);
            $table->decimal('rounding_adjustment', 20, 2)->default(0);
            $table->json('inputs');
            $table->json('rules_snapshot')->nullable();
            $table->json('posting_components')->nullable();
            $table->string('in_force_key')->nullable()->unique();
            $table->string('legacy_id')->nullable()->unique();
            $table->timestamps();

            $table->index(['taxpayer_id', 'form_type', 'fiscal_year', 'period'], 'ica_tax_declarations_return_index');
            $table->index(['status', 'fiscal_year']);
        });

        Schema::create('ica_tax_declaration_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('declaration_id')->constrained('ica_tax_declarations')->cascadeOnUpdate()->cascadeOnDelete();
            $table->unsignedTinyInteger('line');
            $table->foreignId('concept_id')->nullable()->constrained('ica_tax_concepts')->cascadeOnUpdate()->nullOnDelete();
            $table->decimal('calculated_amount', 20, 2);
            $table->decimal('amount', 20, 2);
            $table->boolean('is_override')->default(false);
            $table->string('override_reason')->nullable();
            $table->json('explanation')->nullable();
            $table->timestamps();

            $table->unique(['declaration_id', 'line']);
        });

        Schema::create('ica_tax_declaration_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('declaration_id')->constrained('ica_tax_declarations')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('economic_activity_id')->nullable()->constrained('ica_tax_economic_activities')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignUlid('establishment_id')->nullable()->constrained('ica_tax_establishments')->cascadeOnUpdate()->nullOnDelete();
            $table->string('activity_code');
            $table->string('activity_name');
            $table->decimal('rate_per_mil', 8, 3);
            $table->decimal('income', 20, 2);
            $table->decimal('tax', 20, 2);
            $table->timestamps();
        });

        Schema::create('ica_tax_declaration_sanctions', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('declaration_id')->constrained('ica_tax_declarations')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('sanction_rule_id')->nullable()->constrained('ica_tax_sanction_rules')->cascadeOnUpdate()->nullOnDelete();
            $table->string('kind');
            $table->string('financiero_code')->nullable();
            $table->decimal('calculated_amount', 20, 2);
            $table->decimal('amount', 20, 2);
            $table->boolean('is_override')->default(false);
            $table->string('override_reason')->nullable();
            $table->json('explanation')->nullable();
            $table->timestamps();
        });

        Schema::create('ica_tax_payment_slips', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedBigInteger('number')->unique();
            $table->foreignUlid('declaration_id')->constrained('ica_tax_declarations')->cascadeOnUpdate()->restrictOnDelete();
            $table->unsignedTinyInteger('installment')->nullable();
            $table->string('status');
            $table->decimal('capital', 20, 2);
            $table->decimal('interest', 20, 2)->default(0);
            $table->decimal('discount', 20, 2)->default(0);
            $table->decimal('total', 20, 2);
            $table->json('breakdown');
            $table->date('issued_on');
            $table->date('expires_on');
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_reference')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('office_users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps();

            $table->index(['declaration_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ica_tax_payment_slips');
        Schema::dropIfExists('ica_tax_declaration_sanctions');
        Schema::dropIfExists('ica_tax_declaration_activities');
        Schema::dropIfExists('ica_tax_declaration_lines');
        Schema::dropIfExists('ica_tax_declarations');
        Schema::dropIfExists('ica_tax_establishment_activities');
        Schema::dropIfExists('ica_tax_establishments');
        Schema::dropIfExists('ica_tax_taxpayer_representatives');
        Schema::dropIfExists('ica_tax_taxpayers');
        Schema::dropIfExists('ica_tax_sanction_rules');
        Schema::dropIfExists('ica_tax_discounts');
        Schema::dropIfExists('ica_tax_due_dates');
        Schema::dropIfExists('ica_tax_concept_rates');
        Schema::dropIfExists('ica_tax_concepts');
        Schema::dropIfExists('ica_tax_economic_activity_rates');
        Schema::dropIfExists('ica_tax_economic_activities');
        Schema::dropIfExists('ica_tax_year_settings');
    }
};
