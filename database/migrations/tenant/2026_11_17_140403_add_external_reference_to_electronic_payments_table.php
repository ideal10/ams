<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A payment that settles a document AMS does not model, such as a Financiero
 * property tax agreement installment paid through the eCollect ERP Agent, has
 * no payable. The document it settles is named here instead, e.g.
 * `financiero-agreement:42:installment:3`, so the same document cannot be
 * paid twice before staff book it in Financiero.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('electronic_payments', function (Blueprint $table) {
            $table->string('external_reference')->nullable()->after('payable_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('electronic_payments', function (Blueprint $table) {
            $table->dropIndex(['external_reference']);
            $table->dropColumn('external_reference');
        });
    }
};
