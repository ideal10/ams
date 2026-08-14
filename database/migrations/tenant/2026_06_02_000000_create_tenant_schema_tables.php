<?php

use App\Private\Models\Treasury\FiscalUnit;
use App\Private\Models\Treasury\PropertyTax\EconomicDestination;
use App\Private\Models\Treasury\PropertyType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('private_users', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('username')->unique();
            $table->string('name');
            $table->string('identification_type')->nullable();
            $table->string('identification_number')->nullable();
            $table->string('email')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('address')->nullable();
            $table->string('password')->nullable();
            $table->rememberToken();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('public_users', function (Blueprint $table) {
            $table->ulid('id')->primary();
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
            $table->string('tokenable_id');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['tokenable_type', 'tokenable_id']);
        });

        Schema::create('fiscal_units', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(true);
            $table->string('name')->unique();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('fiscal_unit_ranges', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(true);
            $table->string('name')->nullable();
            $table->decimal('start', 29, 2)->nullable();
            $table->decimal('end', 29, 2)->nullable();
            $table->foreignIdFor(FiscalUnit::class, 'unit_id')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('fiscal_unit_values', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(true);
            $table->decimal('value', 29, 2);
            $table->year('applies_in_year');
            $table->foreignIdFor(FiscalUnit::class, 'unit_id')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('interest_rates', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(true);
            $table->year('applies_in_year');
            $table->smallInteger('applies_in_month');
            $table->decimal('late_rate', 8, 2)->default(0);
            $table->decimal('current_rate', 8, 2)->default(0);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_types', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(true);
            $table->string('name');
            $table->string('code')->unique();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('properties', function (Blueprint $table) {
            $table->ulid('id')->primary();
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

        Schema::create('property_records', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->year('fiscal_year');
            $table->text('address');
            $table->decimal('appraisal_value', 29, 2);
            $table->unsignedSmallInteger('stratum')->nullable();
            $table->decimal('hectares', 11, 2);
            $table->decimal('square_meters', 11, 2);
            $table->decimal('built_area', 11, 2);
            $table->decimal('rate_per_mille', 10, 4)->nullable();
            $table->char('property_id', 26);
            $table->foreignIdFor(PropertyType::class, 'property_type_id')
                ->nullable()
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->string('economic_destination_code')->nullable();
            $table->foreignIdFor(EconomicDestination::class, 'economic_destination_id')
                ->nullable()
                ->constrained('property_tax_economic_destinations')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('property_id')->references('id')->on('properties')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('property_owners', function (Blueprint $table) {
            $table->ulid('id')->primary();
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
            $table->boolean('is_active')->default(true);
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
            $table->boolean('is_active')->default(true);
            $table->decimal('value', 8, 2);
            $table->year('applies_from_year')->nullable();
            $table->year('applies_to_year')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_tax_statutes', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(true);
            $table->string('name');
            $table->year('applies_from_year')->nullable();
            $table->year('applies_to_year')->nullable();
            $table->smallInteger('applies_from_month')->nullable();
            $table->smallInteger('applies_to_month')->nullable();
            $table->decimal('administrative_charge', 10, 2)->nullable();
            $table->boolean('has_incentive_discount_on_debt')->default(true);
            $table->year('interest_start_year')->nullable();
            $table->smallInteger('interest_start_month')->nullable();
            $table->smallInteger('due_date_offset')->nullable();
            $table->boolean('round_to_thousands')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_tax_concept_rate_filters', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->json('values');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_tax_concept_caps', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->json('values');
            $table->smallInteger('priority')->default(100);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_tax_concepts', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(true);
            $table->string('type');
            $table->decimal('min_value', 8, 2)->nullable();
            $table->boolean('has_incentive_discount')->default(false);
            $table->boolean('has_interest')->default(true);
            $table->boolean('has_interest_discount')->default(true);
            $table->foreignId('statute_id')->constrained('property_tax_statutes')->cascadeOnUpdate()->cascadeOnDelete();
            $table->unsignedBigInteger('parent_concept_id')->nullable();
            $table->string('parent_concept_type')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_tax_concept_rates', function (Blueprint $table) {
            $table->id();
            $table->decimal('value', 8, 2);
            $table->decimal('divisor', 8, 2)->nullable();
            // A rate's primary reason for existing alongside sibling rates on the
            // same Concept is its filters (different property segments paying
            // different amounts), not a fiscal period — so the applicability
            // window is optional/exceptional: a rate with no window applies
            // indefinitely.
            $table->year('applies_from_year')->nullable();
            $table->year('applies_to_year')->nullable();
            $table->smallInteger('applies_from_month')->nullable();
            $table->smallInteger('applies_to_month')->nullable();
            $table->foreignId('concept_id')->constrained('property_tax_concepts')->cascadeOnUpdate()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('property_tax_concept_applied_caps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('concept_id')->constrained('property_tax_concepts')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('concept_cap_id')->constrained('property_tax_concept_caps')->cascadeOnUpdate()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('property_tax_concept_rate_applied_filters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('concept_rate_id')
                ->constrained('property_tax_concept_rates')
                ->name('concept_rate_applied_filters_rate_id_foreign')
                ->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('concept_rate_filter_id')
                ->constrained('property_tax_concept_rate_filters')
                ->name('concept_rate_applied_filters_filter_id_foreign')
                ->cascadeOnUpdate()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('property_tax_mass_account_statement_generations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name')->nullable();
            $table->string('state')->default('pending');
            $table->decimal('minimum_debt', 29, 2)->nullable();
            $table->decimal('maximum_debt', 29, 2)->nullable();
            $table->year('from_year')->nullable();
            $table->year('to_year')->nullable();
            $table->json('property_type_ids')->nullable();
            $table->string('path')->nullable();
            $table->unsignedInteger('total_count')->default(0);
            $table->unsignedInteger('processed_count')->default(0);
            $table->json('log_entries')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_tax_account_statements', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('property_id')->nullable();
            $table->ulid('mass_account_statement_generation_id')->nullable();
            $table->integer('consecutive')->default(0)->unique();
            $table->json('years');
            $table->decimal('administrative_charge', 10, 2)->nullable();
            $table->timestamp('valid_before')->nullable();
            $table->string('ip')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('property_id')->references('id')->on('properties')->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('mass_account_statement_generation_id', 'pt_acct_stmts_mass_gen_fk')
                ->references('id')
                ->on('property_tax_mass_account_statement_generations')
                ->nullOnDelete();
        });

        Schema::create('property_tax_authorized_invoices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('property_id')->nullable();
            $table->ulid('account_statement_id')->nullable();
            $table->integer('consecutive')->unique();
            $table->decimal('amount', 29, 2);
            $table->decimal('administrative_charge', 10, 2)->nullable();
            $table->json('years');
            $table->timestamp('due_date');
            $table->string('barcode_string')->nullable();
            $table->binary('barcode_bytes')->nullable();
            $table->string('ip')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('property_id')->references('id')->on('properties')->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('account_statement_id', 'pt_auth_invoices_acct_stmt_fk')
                ->references('id')
                ->on('property_tax_account_statements')
                ->nullOnDelete()
                ->cascadeOnUpdate();
        });

        Schema::create('property_tax_agreements', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('property_id')->nullable();
            $table->ulid('account_statement_id')->nullable();
            $table->integer('consecutive')->unique();
            $table->decimal('total_amount', 29, 2);
            $table->json('years');
            $table->timestamp('agreed_at');
            $table->timestamp('annulled_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('ip')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('property_id')->references('id')->on('properties')->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('account_statement_id', 'pt_agreements_acct_stmt_fk')
                ->references('id')
                ->on('property_tax_account_statements')
                ->nullOnDelete()
                ->cascadeOnUpdate();
        });

        Schema::create('property_tax_agreement_installments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('agreement_id');
            $table->unsignedInteger('number');
            $table->date('due_date');
            $table->decimal('amount', 29, 2);
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->foreign('agreement_id', 'pt_agreement_installments_agreement_fk')
                ->references('id')
                ->on('property_tax_agreements')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
        });

        Schema::create('property_tax_agreement_payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('agreement_id');
            $table->integer('consecutive')->unique();
            $table->decimal('amount', 29, 2);
            $table->string('ip')->nullable();
            $table->ulid('private_user_id')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();

            $table->foreign('agreement_id', 'pt_agreement_payments_agreement_fk')
                ->references('id')
                ->on('property_tax_agreements')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->foreign('private_user_id')->references('id')->on('private_users')->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::create('property_tax_agreement_payment_installments', function (Blueprint $table) {
            $table->id();
            $table->ulid('agreement_payment_id');
            $table->ulid('agreement_installment_id');
            $table->decimal('amount', 29, 2);
            $table->timestamps();

            $table->foreign('agreement_payment_id', 'pt_agreement_pay_installments_payment_fk')
                ->references('id')
                ->on('property_tax_agreement_payments')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->foreign('agreement_installment_id', 'pt_agreement_pay_installments_installment_fk')
                ->references('id')
                ->on('property_tax_agreement_installments')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
        });

        Schema::create('property_tax_invoices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('property_id')->nullable();
            $table->integer('consecutive')->unique();
            $table->decimal('amount', 29, 2);
            $table->decimal('administrative_charge', 10, 2)->nullable();
            $table->json('years');
            $table->timestamp('due_date');
            $table->string('barcode_string')->nullable();
            $table->binary('barcode_bytes')->nullable();
            $table->string('ip')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('property_id')->references('id')->on('properties')->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::create('property_tax_persuasive_invoice_generations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name')->nullable();
            $table->unsignedInteger('from_consecutive')->default(1);
            $table->string('state')->default('pending');
            $table->decimal('minimum_debt', 29, 2)->nullable();
            $table->decimal('maximum_debt', 29, 2)->nullable();
            $table->year('from_year')->nullable();
            $table->year('to_year')->nullable();
            $table->json('property_type_ids')->nullable();
            $table->string('folder')->nullable();
            $table->unsignedInteger('total_count')->default(0);
            $table->unsignedInteger('processed_count')->default(0);
            $table->json('log_entries')->nullable();
            $table->longText('exception')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('property_tax_persuasive_invoices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('property_id')->nullable();
            $table->ulid('persuasive_invoice_generation_id')->nullable();
            $table->integer('consecutive');
            $table->decimal('amount', 29, 2);
            $table->decimal('administrative_charge', 10, 2)->nullable();
            $table->decimal('prior_years_amount', 29, 2)->nullable();
            $table->integer('prior_years_from')->nullable();
            $table->integer('prior_years_to')->nullable();
            $table->decimal('prior_years_predial', 29, 2)->nullable();
            $table->decimal('prior_years_interest', 29, 2)->nullable();
            $table->decimal('prior_years_sobretasa', 29, 2)->nullable();
            $table->decimal('prior_years_descuento', 29, 2)->nullable();
            $table->json('years');
            $table->timestamp('due_date')->nullable();
            $table->string('barcode_string')->nullable();
            $table->binary('barcode_bytes')->nullable();
            $table->string('ip')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('property_id')
                ->references('id')->on('properties')
                ->nullOnDelete()->cascadeOnUpdate();

            $table->foreign('persuasive_invoice_generation_id', 'pt_persuasive_invs_gen_fk')
                ->references('id')->on('property_tax_persuasive_invoice_generations')
                ->nullOnDelete();
        });

        Schema::create('property_tax_payment_receipts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->integer('consecutive')->unique();
            $table->ulidMorphs('payable');
            $table->decimal('amount', 29, 2);
            $table->string('ip')->nullable();
            $table->ulid('private_user_id')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();

            $table->foreign('private_user_id')->references('id')->on('private_users')->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::create('property_tax_clearance_certificates', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('property_id')->nullable();
            $table->integer('consecutive')->nullable()->unique();
            $table->timestamp('valid_until')->nullable();
            $table->string('purpose')->nullable();
            $table->string('ip')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('property_id')->references('id')->on('properties')->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::create('electronic_payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('status')->default('created');
            $table->string('provider')->nullable();
            $table->decimal('amount', 29, 2);
            $table->string('currency')->nullable();
            $table->string('service_currency')->nullable();
            $table->decimal('service_currency_rate', 8, 2)->nullable();
            $table->string('redirect_url')->nullable();
            $table->string('payment_url')->nullable();
            $table->string('service_transaction_id')->nullable();
            $table->string('cus')->nullable();
            $table->ulidMorphs('payable');
            $table->json('service_data')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['service_transaction_id', 'payable_type', 'payable_id'], 'electronic_payments_ticket_unique');
        });

        Schema::create('property_tax_assessments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->year('fiscal_year');
            $table->decimal('total_value', 29, 2);
            $table->decimal('total_interest', 29, 2)->nullable();
            $table->decimal('total_incentive_discount', 29, 2)->nullable();
            $table->decimal('total_interest_discount', 29, 2)->nullable();
            $table->decimal('total', 29, 2);
            $table->decimal('days_of_delay', 8, 2)->nullable();
            $table->ulid('record_id');
            $table->foreignId('statute_id')->constrained('property_tax_statutes')->cascadeOnUpdate()->cascadeOnDelete();
            $table->unsignedBigInteger('incentive_discount_id')->nullable();
            $table->unsignedBigInteger('interest_discount_id')->nullable();
            $table->nullableUlidMorphs('assessable');
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('record_id')->references('id')->on('property_records')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('property_tax_assessment_details', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('type');
            $table->decimal('value', 29, 2);
            $table->decimal('gross_value', 29, 2)->nullable();
            $table->decimal('net_value', 29, 2)->nullable();
            $table->decimal('interest', 29, 2)->nullable();
            $table->decimal('incentive_discount', 29, 2)->nullable();
            $table->decimal('interest_discount', 29, 2)->nullable();
            $table->decimal('total', 29, 2);
            $table->json('applied_caps')->nullable();
            $table->foreignId('concept_rate_id')->nullable()->constrained('property_tax_concept_rates')->cascadeOnUpdate()->nullOnDelete();
            $table->ulid('assessment_id');
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('assessment_id')->references('id')->on('property_tax_assessments')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('property_tax_forgiveness', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('property_id')->nullable();
            $table->string('reason');
            $table->json('years')->nullable();
            $table->decimal('amount', 29, 2)->nullable();
            $table->string('resolution_number')->nullable();
            $table->integer('consecutive')->nullable()->unique();
            $table->string('document_path')->nullable();
            $table->string('document_filename')->nullable();
            $table->string('ip')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('property_id')->references('id')->on('properties')->nullOnDelete()->cascadeOnUpdate();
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
            $table->foreignId('import_result_id')
                ->constrained('property_data_import_results')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->unsignedInteger('line')->nullable();
            $table->text('exception')->nullable();
            $table->date('date')->nullable();
            $table->string('cadastral_code')->nullable();
            $table->string('property_type')->nullable();
            $table->string('owner_order')->nullable();
            $table->string('owner_total')->nullable();
            $table->string('stratum')->nullable();
            $table->string('owner_name')->nullable();
            $table->string('document_type')->nullable();
            $table->string('document')->nullable();
            $table->text('address')->nullable();
            $table->string('economic_destination')->nullable();
            $table->decimal('hectares', 11, 2)->nullable();
            $table->decimal('square_meters', 11, 2)->nullable();
            $table->decimal('constructed_area', 11, 2)->nullable();
            $table->decimal('appraisal_value', 29, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('property_tax_assessments_documents', function (Blueprint $table) {
            $table->id();
            $table->ulid('assessment_id');
            $table->string('document_type');
            $table->ulid('document_id');
            $table->index(
                ['document_type', 'document_id'],
                'pta_docs_morph_idx'
            );
            $table->timestamps();

            $table->foreign('assessment_id')->references('id')->on('property_tax_assessments')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('ica_tax_economic_activities', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(true);
            $table->string('code');
            $table->string('name');
            $table->decimal('rate', 8, 3);
            $table->string('division_code')->nullable();
            $table->string('group_code')->nullable();
            $table->string('section_code')->nullable();
            $table->unsignedInteger('version');
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['code', 'version']);
        });

        Schema::create('ica_tax_concepts', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(true);
            $table->string('type');
            $table->decimal('value', 8, 2);
            $table->year('applies_from_year');
            $table->year('applies_to_year')->nullable();
            $table->string('legacy_concept_code')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('ica_tax_sanctions', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(true);
            $table->string('name');
            $table->decimal('rate', 8, 2);
            $table->string('legacy_sanction_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('ica_tax_declarations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->year('fiscal_year');
            $table->string('taxpayer_identification_number');
            $table->string('calculation_mode')->default('automatic');
            $table->decimal('industria_tax_value', 29, 2)->nullable();
            $table->decimal('billboard_tax_value', 29, 2)->nullable();
            $table->decimal('additional_financial_units_value', 29, 2)->nullable();
            $table->decimal('fire_department_surcharge_value', 29, 2)->nullable();
            $table->decimal('security_surcharge_value', 29, 2)->nullable();
            $table->decimal('total_tax_due', 29, 2)->nullable();
            $table->decimal('exemption_value', 29, 2)->nullable();
            $table->decimal('withholdings_value', 29, 2)->nullable();
            $table->decimal('self_withholdings_value', 29, 2)->nullable();
            $table->decimal('prior_year_advance_value', 29, 2)->nullable();
            $table->decimal('next_year_advance_value', 29, 2)->nullable();
            $table->decimal('sanctions_value', 29, 2)->nullable();
            $table->decimal('prior_favor_balance_value', 29, 2)->nullable();
            $table->decimal('total_balance_due', 29, 2)->nullable();
            $table->decimal('total_favor_balance', 29, 2)->nullable();
            $table->decimal('amount_to_pay', 29, 2)->nullable();
            $table->decimal('discount_percentage', 5, 2)->nullable();
            $table->decimal('prompt_payment_discount_value', 29, 2)->nullable();
            $table->decimal('interest_percentage', 5, 2)->nullable();
            $table->decimal('late_payment_interest_value', 29, 2)->nullable();
            $table->decimal('total_payable', 29, 2)->nullable();
            $table->decimal('voluntary_payment_value', 29, 2)->nullable();
            $table->decimal('total', 29, 2)->nullable();
            $table->boolean('minimum_wage_floor_applied')->default(false);
            $table->string('legacy_declaration_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('ica_tax_declaration_taxable_bases', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->decimal('gross_income', 29, 2)->default(0);
            $table->decimal('income_outside_municipality', 29, 2)->default(0);
            $table->decimal('income_in_municipality', 29, 2)->default(0);
            $table->decimal('returns_rebates_discounts', 29, 2)->default(0);
            $table->decimal('export_income', 29, 2)->default(0);
            $table->decimal('fixed_asset_sales_income', 29, 2)->default(0);
            $table->decimal('excluded_income', 29, 2)->default(0);
            $table->decimal('exempt_income', 29, 2)->default(0);
            $table->decimal('taxable_base', 29, 2)->default(0);
            $table->decimal('installed_capacity_kw', 29, 2)->nullable();
            $table->decimal('energy_law_56_tax_value', 29, 2)->nullable();
            $table->ulid('declaration_id')->unique();
            $table->timestamps();

            $table->foreign('declaration_id')->references('id')->on('ica_tax_declarations')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('ica_tax_declaration_activity_details', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->decimal('income', 29, 2);
            $table->decimal('rate', 8, 3);
            $table->decimal('value', 29, 2);
            $table->foreignId('economic_activity_id')->nullable()->constrained(table: 'ica_tax_economic_activities', indexName: 'ica_decl_activity_details_activity_id_fk')->nullOnDelete()->cascadeOnUpdate();
            $table->ulid('declaration_id');
            $table->timestamps();

            $table->foreign('declaration_id')->references('id')->on('ica_tax_declarations')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('ica_tax_declaration_sanctions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->decimal('value', 29, 2);
            $table->foreignId('sanction_id')->nullable()->constrained('ica_tax_sanctions')->nullOnDelete()->cascadeOnUpdate();
            $table->ulid('declaration_id');
            $table->timestamps();

            $table->foreign('declaration_id')->references('id')->on('ica_tax_declarations')->cascadeOnUpdate()->cascadeOnDelete();
        });

        Schema::create('payroll_sheets', function (Blueprint $table) {
            $table->id();
            $table->string('filename');
            $table->string('path');
            $table->year('fiscal_year');
            $table->integer('month');
            $table->string('operator');
            $table->boolean('approved')->default(false);
            $table->ulid('private_user_id')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('private_user_id')->references('id')->on('private_users')->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::create('payroll_sheet_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_sheet_id')->constrained('payroll_sheets')->cascadeOnDelete();
            $table->string('identification_number');
            $table->string('identification_type')->default('cc');
            $table->integer('start_day')->nullable();
            $table->integer('end_day')->nullable();
            $table->integer('days');
            $table->boolean('is_vacation');
            $table->boolean('is_sick_leave');
            $table->double('ibc', 32, 2);
            $table->double('arl', 32, 2);
            $table->double('ibc_arl', 32, 2);
            $table->double('employee_pension', 32, 2);
            $table->double('employer_pension', 32, 2);
            $table->double('total_pension', 32, 2);
            $table->double('solidarity_fund', 32, 2);
            $table->double('employee_health', 32, 2);
            $table->double('employer_health', 32, 2);
            $table->double('total_health', 32, 2);
            $table->double('payroll_tax_ibc', 32, 2);
            $table->double('cajacf', 32, 2);
            $table->double('sena', 32, 2);
            $table->double('icbf', 32, 2);
            $table->double('technical_institutes', 32, 2);
            $table->double('esap', 32, 2);
        });

        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->string('log_name')->nullable()->index();
            $table->text('description');
            // The package's own stub uses nullableMorphs() (integer _id), but
            // every subject/causer model in this app (PrivateUser, Agreement,
            // AuthorizedInvoice, ClearanceCertificate, Forgiveness) uses ULID
            // keys — nullableUlidMorphs() matches the convention already used
            // elsewhere in this file (e.g. `assessable`, line ~542).
            $table->nullableUlidMorphs('subject', 'subject');
            $table->string('event')->nullable();
            $table->nullableUlidMorphs('causer', 'causer');
            $table->json('attribute_changes')->nullable();
            $table->json('properties')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_log');
        Schema::dropIfExists('payroll_sheet_entries');
        Schema::dropIfExists('payroll_sheets');
        Schema::dropIfExists('ica_tax_declaration_sanctions');
        Schema::dropIfExists('ica_tax_declaration_activity_details');
        Schema::dropIfExists('ica_tax_declaration_taxable_bases');
        Schema::dropIfExists('ica_tax_declarations');
        Schema::dropIfExists('ica_tax_sanctions');
        Schema::dropIfExists('ica_tax_concepts');
        Schema::dropIfExists('ica_tax_economic_activities');
        Schema::dropIfExists('property_tax_assessments_documents');
        Schema::dropIfExists('property_data_import_result_details');
        Schema::dropIfExists('property_data_import_results');
        Schema::dropIfExists('property_tax_forgiveness');
        Schema::dropIfExists('property_tax_assessment_details');
        Schema::dropIfExists('property_tax_assessments');
        Schema::dropIfExists('electronic_payments');
        Schema::dropIfExists('property_tax_clearance_certificates');
        Schema::dropIfExists('property_tax_payment_receipts');
        Schema::dropIfExists('property_tax_persuasive_invoices');
        Schema::dropIfExists('property_tax_persuasive_invoice_generations');
        Schema::dropIfExists('property_tax_invoices');
        Schema::dropIfExists('property_tax_agreement_payment_installments');
        Schema::dropIfExists('property_tax_agreement_payments');
        Schema::dropIfExists('property_tax_agreement_installments');
        Schema::dropIfExists('property_tax_agreements');
        Schema::dropIfExists('property_tax_authorized_invoices');
        Schema::dropIfExists('property_tax_account_statements');
        Schema::dropIfExists('property_tax_mass_account_statement_generations');
        Schema::dropIfExists('property_tax_concept_rate_applied_filters');
        Schema::dropIfExists('property_tax_concept_applied_caps');
        Schema::dropIfExists('property_tax_concept_rates');
        Schema::dropIfExists('property_tax_concepts');
        Schema::dropIfExists('property_tax_concept_caps');
        Schema::dropIfExists('property_tax_concept_rate_filters');
        Schema::dropIfExists('property_tax_statutes');
        Schema::dropIfExists('property_tax_interest_discounts');
        Schema::dropIfExists('property_tax_incentive_discounts');
        Schema::dropIfExists('property_owners');
        Schema::dropIfExists('property_records');
        Schema::dropIfExists('property_tax_economic_destinations');
        Schema::dropIfExists('properties');
        Schema::dropIfExists('property_types');
        Schema::dropIfExists('interest_rates');
        Schema::dropIfExists('fiscal_unit_values');
        Schema::dropIfExists('fiscal_unit_ranges');
        Schema::dropIfExists('fiscal_units');
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('public_users');
        Schema::dropIfExists('private_users');
    }
};
