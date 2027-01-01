<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When an invoice had been annulled before a payment that was already on its
 * way undid it. The annulment is in force again if that payment is undone.
 */
return new class extends Migration
{
    private const TABLES = ['property_tax_invoices', 'property_tax_authorized_invoices'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->timestamp('suspended_annulled_at')->nullable());
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('suspended_annulled_at'));
        }
    }
};
