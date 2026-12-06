<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central entity registry for the IDEAL.10 ecosystem: one row for every
 * organization served, with an optional AMS tenant, a parent/level hierarchy
 * and the Office/Counter portal switches. See docs/plans/ideal10-ecosystem.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entity_levels', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('entities', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('tenant_id')->nullable()->unique();
            $table->ulid('parent_id')->nullable()->index();
            $table->foreignId('entity_level_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_office_enabled')->default(false);
            $table->boolean('is_counter_enabled')->default(false);
            $table->json('branding')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::table('entities', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('entities')->nullOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entities');
        Schema::dropIfExists('entity_levels');
    }
};
