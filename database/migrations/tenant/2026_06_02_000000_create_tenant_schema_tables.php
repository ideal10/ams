<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('private_users', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->string('username')->unique();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('address')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('public_users', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->string('username')->nullable();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone_number')->nullable();
            $table->string('address')->nullable();
            $table->string('identification_type')->nullable();
            $table->string('identification_number')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('tokenable_type');
            $table->unsignedBigInteger('tokenable_id');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['tokenable_type', 'tokenable_id']);
        });

        Schema::create('currency_units', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('currency_unit_ranges', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->decimal('start', 29, 2)->nullable();
            $table->decimal('end', 29, 2)->nullable();
            $table->foreignId('unit_id')->constrained('currency_units')->cascadeOnUpdate()->cascadeOnDelete();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('currency_unit_values', function (Blueprint $table) {
            $table->id();
            $table->decimal('value', 29, 2);
            $table->year('applies_in_year');
            $table->foreignId('unit_id')->constrained('currency_units')->cascadeOnUpdate()->cascadeOnDelete();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('interest_rates', function (Blueprint $table) {
            $table->id();
            $table->year('applies_in_year');
            $table->smallInteger('applies_in_month');
            $table->decimal('late_rate', 8, 2)->default(0);
            $table->decimal('current_rate', 8, 2)->default(0);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('properties', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->string('registration_number')->nullable();
            $table->string('cadastral_code')->unique('properties_unique');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_tax_economic_destinations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_tax_economic_destination_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique('property_tax_economic_destination_codes_unique');
            $table->unsignedBigInteger('destination_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_records', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->year('fiscal_year');
            $table->text('address');
            $table->decimal('appraisal_value', 29, 2);
            $table->unsignedSmallInteger('stratum')->nullable();
            $table->decimal('hectares', 11, 2);
            $table->decimal('square_meters', 11, 2);
            $table->decimal('built_area', 11, 2);
            $table->char('property_id', 26);
            $table->foreignId('property_type_id')->constrained('property_types')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('economic_destination_code_id')
                ->constrained('property_tax_economic_destination_codes')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('property_id')->references('id')->on('properties')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('property_owners', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->year('fiscal_year');
            $table->tinyText('name');
            $table->string('identification_type');
            $table->string('identification_number');
            $table->smallInteger('order');
            $table->smallInteger('total')->nullable();
            $table->boolean('is_main')->default(false);
            $table->char('property_id', 26);
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('property_id')->references('id')->on('properties')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('property_tax_incentive_discounts', function (Blueprint $table) {
            $table->id();
            $table->decimal('value', 8, 2);
            $table->smallInteger('applies_from_month')->nullable();
            $table->smallInteger('applies_to_month')->nullable();
            $table->year('applies_from_year')->nullable();
            $table->year('applies_to_year')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_tax_interest_discounts', function (Blueprint $table) {
            $table->id();
            $table->decimal('value', 8, 2);
            $table->year('applies_from_year')->nullable();
            $table->year('applies_to_year')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_tax_statutes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->year('applies_from_year')->nullable();
            $table->year('applies_to_year')->nullable();
            $table->smallInteger('applies_from_month')->nullable();
            $table->smallInteger('applies_to_month')->nullable();
            $table->decimal('administrative_charge', 10, 2)->nullable();
            $table->boolean('has_incentive_discount_on_debt')->default(true);
            $table->year('interest_start_year')->nullable();
            $table->smallInteger('interest_start_month')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_tax_rate_filters', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->json('values');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_tax_rate_settings', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->decimal('value', 8, 2);
            $table->decimal('min_value', 8, 2)->nullable();
            $table->decimal('divisor', 8, 2)->nullable();
            $table->year('applies_from_year');
            $table->year('applies_to_year')->nullable();
            $table->smallInteger('applies_from_month');
            $table->smallInteger('applies_to_month')->nullable();
            $table->boolean('has_incentive_discount')->default(false);
            $table->boolean('has_interest')->default(true);
            $table->boolean('has_interest_discount')->default(true);
            $table->foreignId('statute_id')->constrained('property_tax_statutes')->cascadeOnUpdate()->cascadeOnDelete();
            $table->unsignedBigInteger('filter_id')->nullable();
            $table->unsignedBigInteger('cap_id')->nullable();
            $table->unsignedBigInteger('parent_rate_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_tax_filter_rate', function (Blueprint $table) {
            $table->id();
            $table->foreignId('filter_id')->constrained('property_tax_rate_filters')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('rate_id')->constrained('property_tax_rate_settings')->cascadeOnUpdate()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('property_tax_account_statements', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->json('years');
            $table->timestamp('valid_before');
            $table->string('ip')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_tax_invoices', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->json('years');
            $table->string('barcode_string');
            $table->binary('barcode_bytes');
            $table->string('ip');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_tax_mass_account_generations', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->string('name')->nullable();
            $table->string('state')->default('pending');
            $table->decimal('minimum_debt', 29, 2)->default(0);
            $table->decimal('maximum_debt', 29, 2)->default(0);
            $table->year('from_year')->nullable();
            $table->year('to_year')->nullable();
            $table->json('property_type_ids');
            $table->string('path');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_tax_assessments', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->year('fiscal_year');
            $table->decimal('total_value', 10, 2);
            $table->decimal('total_interest', 10, 2)->nullable();
            $table->decimal('total_incentive_discount', 10, 2)->nullable();
            $table->decimal('total_interest_discount', 10, 2)->nullable();
            $table->decimal('total', 10, 2);
            $table->decimal('days_of_delay', 8, 2)->nullable();
            $table->char('record_id', 26);
            $table->foreignId('statute_id')->constrained('property_tax_statutes')->cascadeOnUpdate()->cascadeOnDelete();
            $table->unsignedBigInteger('incentive_discount_id')->nullable();
            $table->unsignedBigInteger('interest_discount_id')->nullable();
            $table->string('assessable_type')->nullable();
            $table->char('assessable_id', 26)->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('record_id')->references('id')->on('property_records')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('property_tax_assessment_details', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->decimal('value', 10, 2);
            $table->decimal('interest', 10, 2)->nullable();
            $table->decimal('incentive_discount', 10, 2)->nullable();
            $table->decimal('interest_discount', 10, 2)->nullable();
            $table->decimal('total', 10, 2);
            $table->foreignId('rate_id')->constrained('property_tax_rate_settings')->cascadeOnUpdate()->cascadeOnDelete();
            $table->char('assessment_id', 26);
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('assessment_id')->references('id')->on('property_tax_assessments')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('property_tax_forgiveness', function (Blueprint $table) {
            $table->id();
            $table->string('reason');
            $table->string('ip')->nullable();
            $table->timestamp('forgiven_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_data_import_results', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->string('status')->default('pending');
            $table->string('filename');
            $table->string('file');
            $table->longText('exception')->nullable();
            $table->string('ip')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('property_data_import_result_details', function (Blueprint $table) {
            $table->id();
            $table->json('data');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_data_import_result_details');
        Schema::dropIfExists('property_data_import_results');
        Schema::dropIfExists('property_tax_forgiveness');
        Schema::dropIfExists('property_tax_assessment_details');
        Schema::dropIfExists('property_tax_assessments');
        Schema::dropIfExists('property_tax_mass_account_generations');
        Schema::dropIfExists('property_tax_invoices');
        Schema::dropIfExists('property_tax_account_statements');
        Schema::dropIfExists('property_tax_filter_rate');
        Schema::dropIfExists('property_tax_rate_settings');
        Schema::dropIfExists('property_tax_rate_filters');
        Schema::dropIfExists('property_tax_statutes');
        Schema::dropIfExists('property_tax_interest_discounts');
        Schema::dropIfExists('property_tax_incentive_discounts');
        Schema::dropIfExists('property_owners');
        Schema::dropIfExists('property_records');
        Schema::dropIfExists('property_tax_economic_destination_codes');
        Schema::dropIfExists('property_tax_economic_destinations');
        Schema::dropIfExists('properties');
        Schema::dropIfExists('property_types');
        Schema::dropIfExists('interest_rates');
        Schema::dropIfExists('currency_unit_values');
        Schema::dropIfExists('currency_unit_ranges');
        Schema::dropIfExists('currency_units');
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('public_users');
        Schema::dropIfExists('private_users');
    }
};
