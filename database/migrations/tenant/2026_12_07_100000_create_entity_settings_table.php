<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The entity's own business data, a single row: the legal name printed on
 * documents, tax identification, contact details, the debit bank account and
 * the payroll operator and persuasive invoice layout the entity uses. These
 * columns used to live on the central `tenants` row (the
 * `copy_central_settings_into_the_tenant_database` migration copies them).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entity_settings', function (Blueprint $table) {
            $table->id();
            $table->string('department')->nullable();
            $table->string('entity')->nullable();
            $table->string('identification_number')->nullable();
            $table->string('identification_type')->nullable();
            $table->string('slogan')->nullable();
            $table->string('address')->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('bank_account')->nullable();
            $table->string('payroll_operator')->nullable();
            $table->string('persuasive_invoice_template')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_settings');
    }
};
