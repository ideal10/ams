<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The department moves to the tenant's `entity_settings`, so the Admin stops
 * sending it when it creates a tenant. The column itself is dropped later,
 * once every tenant has been copied.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('department')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('department')->nullable(false)->change();
        });
    }
};
