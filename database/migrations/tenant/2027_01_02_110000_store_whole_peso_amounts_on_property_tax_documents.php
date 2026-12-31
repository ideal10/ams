<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a document charges per fiscal year, in whole pesos, as it was issued.
 * Kept per document because its assessments, which stay in cents, are shared
 * with other documents. Null on the ones issued before this column.
 */
return new class extends Migration
{
    private const TABLES = [
        'property_tax_account_statements',
        'property_tax_invoices',
        'property_tax_authorized_invoices',
        'property_tax_persuasive_invoices',
        'property_tax_agreements',
        'property_tax_forgiveness',
        'property_tax_exemptions',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->json('year_amounts')->nullable());
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('year_amounts'));
        }
    }
};
