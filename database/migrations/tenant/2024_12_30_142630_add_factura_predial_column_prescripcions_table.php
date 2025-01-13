<?php

use App\Models\Tesoreria\FacturaPredial;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('prescripcions', function (Blueprint $table) {
            $table->dropColumn('data');
            $table->foreignIdFor(FacturaPredial::class)->constrained()->after('ip');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('prescripcions', function (Blueprint $table) {
            $table->dropColumn('factura_predial_id');
            $table->json('data')->after('ip');
        });
    }
};
