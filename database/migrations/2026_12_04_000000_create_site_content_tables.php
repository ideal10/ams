<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central tables behind the marketing site and its admin (formerly the
 * standalone ideal-10.com app), plus the admin locale preference.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description');
            $table->string('svg');
            $table->unsignedInteger('order')->default(0);
            $table->timestamps();
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('img');
            $table->string('original_name')->nullable();
            $table->boolean('extra')->default(false);
            $table->unsignedInteger('order')->default(0);
            $table->timestamps();
        });

        Schema::create('entities', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('logo')->nullable();
            $table->timestamps();
        });

        Schema::create('entity_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->string('name');
            $table->string('href');
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('logo')->nullable();
            $table->unsignedInteger('order')->default(0);
            $table->timestamps();
        });

        Schema::create('product_modules', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('body');
            $table->string('icon')->default('settings');
            $table->boolean('wide')->default(false);
            $table->longText('content')->nullable();
            $table->unsignedInteger('order')->default(0);
            $table->timestamps();
        });

        Schema::create('interest_links', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('url')->nullable();
            $table->string('file')->nullable();
            $table->string('original_name')->nullable();
            $table->unsignedInteger('order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('support_phones', function (Blueprint $table) {
            $table->id();
            $table->string('number');
            $table->enum('type', ['whatsapp', 'dial']);
            $table->unsignedInteger('order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            $table->string('kind')->default('view');
            $table->string('path')->nullable();
            $table->string('referrer_host')->nullable();
            $table->string('device');
            $table->string('visitor');
            $table->date('visited_on');
            $table->timestamp('created_at')->nullable();

            $table->index(['visited_on', 'kind']);
        });

        Schema::table('admin_users', function (Blueprint $table) {
            $table->string('locale', 2)->default('es')->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('admin_users', function (Blueprint $table) {
            $table->dropColumn('locale');
        });

        foreach (['site_visits', 'support_phones', 'interest_links', 'product_modules', 'entity_links', 'entities', 'clients', 'services'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
