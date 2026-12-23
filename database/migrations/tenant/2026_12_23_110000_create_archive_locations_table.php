<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where the paper is kept: deposits, their shelves, tiers and boxes, of the
 * archives of the offices (`management`) or of the central one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archive_locations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->unsignedInteger('number')->unique();
            $table->foreignUlid('parent_id')->nullable()->constrained('archive_locations')->restrictOnUpdate()->restrictOnDelete();
            // The outermost places have no parent, and NULL is never a duplicate.
            $table->string('parent_key', 26)->default('')->comment("The parent, or '' for none: part of the unique key");
            $table->string('archive', 20);
            $table->string('kind', 20);
            $table->string('code', 20);
            $table->string('name', 100)->default('');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['archive', 'parent_key', 'kind', 'code'], 'archive_locations_code_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_locations');
    }
};
