<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * These documents were soft-deleted only to annul them, so the column already
 * holds the annulment date: it gets its own name and the rows keep it.
 */
return new class extends Migration
{
    private const TABLES = [
        'property_tax_invoices',
        'property_tax_authorized_invoices',
        'property_tax_persuasive_invoices',
        'property_tax_clearance_certificates',
        'property_tax_forgiveness',
        'property_tax_exemptions',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->renameColumn('deleted_at', 'annulled_at'));
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->renameColumn('annulled_at', 'deleted_at'));
        }
    }
};
