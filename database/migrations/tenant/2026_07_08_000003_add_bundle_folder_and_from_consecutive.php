<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_tax_persuasive_invoice_generations', function (Blueprint $table) {
            $table->unsignedInteger('from_consecutive')->default(1)->after('name');
            $table->string('bundle_folder')->nullable()->after('path');
            $table->dropColumn(['bundle_state', 'pdf_bundle_path', 'zip_bundle_path']);
        });
    }

    public function down(): void
    {
        Schema::table('property_tax_persuasive_invoice_generations', function (Blueprint $table) {
            $table->dropColumn(['from_consecutive', 'bundle_folder']);
            $table->string('bundle_state')->nullable();
            $table->string('pdf_bundle_path')->nullable();
            $table->string('zip_bundle_path')->nullable();
        });
    }
};
