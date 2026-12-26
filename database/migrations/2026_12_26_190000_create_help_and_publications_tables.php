<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What Ideal 10 writes for every Financiero (ported from ideal-10.com): the
 * help, by module, and the general publications of its home page. Served
 * through the bridge (routes/office/financiero.php).
 *
 * `financiero_module_id` is Financiero's `modulos.id_modulo`, so each user
 * only gets the help of the modules they can open; without it the help is
 * general. Only `published` articles are served. Publications have no drafts:
 * they show between `starts_on` and `ends_on` (inclusive).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_modules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('financiero_module_id')->nullable()->unique();
            $table->unsignedInteger('order')->default(0);
            $table->timestamps();
        });

        Schema::create('help_articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('help_module_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->longText('content')->nullable();
            $table->boolean('published')->default(false);
            $table->unsignedInteger('order')->default(0);
            $table->timestamps();

            $table->index(['help_module_id', 'published', 'order']);
        });

        Schema::create('publications', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->longText('content')->nullable();
            $table->string('image')->nullable();
            $table->string('original_name')->nullable();
            $table->string('link', 500)->nullable();
            $table->date('starts_on')->index();
            $table->date('ends_on')->nullable();
            $table->string('importance', 10)->default('normal');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publications');
        Schema::dropIfExists('help_articles');
        Schema::dropIfExists('help_modules');
    }
};
