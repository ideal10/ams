<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rendering the PDFs of a persuasive invoice generation is a separate job the
 * user starts once the generation itself has finished, so it needs its own
 * state, progress and failure message. `documents_state` stays null until the
 * user starts it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_tax_persuasive_invoice_generations', function (Blueprint $table) {
            $table->string('documents_state')->nullable()->after('processed_count');
            $table->unsignedInteger('documents_processed_count')->default(0)->after('documents_state');
            $table->longText('documents_exception')->nullable()->after('exception');
        });
    }

    public function down(): void
    {
        Schema::table('property_tax_persuasive_invoice_generations', function (Blueprint $table) {
            $table->dropColumn(['documents_state', 'documents_processed_count', 'documents_exception']);
        });
    }
};
