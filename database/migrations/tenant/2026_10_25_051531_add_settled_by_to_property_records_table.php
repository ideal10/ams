<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A record whose debt ended without a payment (a forgiveness/prescripción, an
 * exoneración or an exento) points to the document that settled it. Outstanding
 * debt is every record with neither `paid_at` nor `settled_at`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_records', function (Blueprint $table) {
            $table->timestamp('settled_at')->nullable()->after('paid_at');
            $table->nullableUlidMorphs('settled_by');
        });
    }

    public function down(): void
    {
        Schema::table('property_records', function (Blueprint $table) {
            $table->dropMorphs('settled_by');
            $table->dropColumn('settled_at');
        });
    }
};
