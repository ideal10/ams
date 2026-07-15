<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_tax_authorized_invoices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('property_id')->nullable();
            $table->ulid('account_statement_id');
            $table->integer('consecutive');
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
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_tax_authorized_invoices');
    }
};
