<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The job title printed under the treasurer's name on the documents they
 * sign, e.g. "Tesorera Municipal".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_tax_document_settings', function (Blueprint $table) {
            $table->string('treasurer_title')->nullable()->after('treasurer_name');
        });
    }

    public function down(): void
    {
        Schema::table('property_tax_document_settings', function (Blueprint $table) {
            $table->dropColumn('treasurer_title');
        });
    }
};
