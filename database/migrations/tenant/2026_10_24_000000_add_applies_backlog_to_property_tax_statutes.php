<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A statute with this flag skips the "Law 44 bound the previous year" requirement
 * that otherwise gates Ley 1995 de 2019's cap, letting it apply unconditionally.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_tax_statutes', function (Blueprint $table) {
            $table->boolean('applies_backlog')->default(false)->after('round_to_thousands');
        });
    }

    public function down(): void
    {
        Schema::table('property_tax_statutes', function (Blueprint $table) {
            $table->dropColumn('applies_backlog');
        });
    }
};
