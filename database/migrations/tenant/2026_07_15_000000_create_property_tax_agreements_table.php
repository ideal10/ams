<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_tax_agreements', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('property_id')->nullable();
            $table->ulid('account_statement_id')->nullable();
            $table->integer('consecutive');
            $table->decimal('total_amount', 29, 2);
            $table->json('years');
            $table->timestamp('agreed_at');
            $table->timestamp('annulled_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('ip')->nullable();
            $table->ulid('private_user_id')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('property_id')->references('id')->on('properties')->nullOnDelete()->cascadeOnUpdate();
            $table->foreign('account_statement_id', 'pt_agreements_acct_stmt_fk')
                ->references('id')
                ->on('property_tax_account_statements')
                ->nullOnDelete()
                ->cascadeOnUpdate();
            $table->foreign('private_user_id')->references('id')->on('private_users')->nullOnDelete()->cascadeOnUpdate();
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
            $table->integer('consecutive');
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
    }

    public function down(): void
    {
        Schema::dropIfExists('property_tax_agreement_payment_installments');
        Schema::dropIfExists('property_tax_agreement_payments');
        Schema::dropIfExists('property_tax_agreement_installments');
        Schema::dropIfExists('property_tax_agreements');
    }
};
