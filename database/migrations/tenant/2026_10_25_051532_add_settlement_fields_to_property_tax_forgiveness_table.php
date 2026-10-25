<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A forgiveness (prescripción) is authorized by its uploaded proof document,
 * not by typed text: `reason` goes away and `resolution_number` is only kept for
 * rows imported by `migrate:dfu`. `created_by` records the responsible user and
 * the `financiero_*` columns the state of its accounting voucher.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_tax_forgiveness', function (Blueprint $table) {
            $table->dropColumn('reason');
            $table->ulid('created_by')->nullable()->after('ip');
            $table->unsignedBigInteger('financiero_voucher_number')->nullable()->after('created_by');
            $table->timestamp('financiero_synced_at')->nullable()->after('financiero_voucher_number');
            $table->text('financiero_sync_error')->nullable()->after('financiero_synced_at');

            $table->foreign('created_by')->references('id')->on('private_users')->nullOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::table('property_tax_forgiveness', function (Blueprint $table) {
            $table->dropForeign(['created_by']);
            $table->dropColumn([
                'created_by',
                'financiero_voucher_number',
                'financiero_synced_at',
                'financiero_sync_error',
            ]);
            $table->string('reason')->default('')->after('property_id');
        });
    }
};
