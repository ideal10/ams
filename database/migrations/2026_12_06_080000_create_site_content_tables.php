<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Central tables behind the marketing site and its admin (formerly the
 * standalone ideal-10.com app), plus the admin locale preference. Runs after
 * entity-portals' `entities` table, which it extends with product links.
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

        // Directory entities are the ecosystem-wide `entities` table created by
        // entity-portals; the site adds the client logo they may reuse, the
        // subdomain their Financiero and AMS hosts share, whether the public
        // Site directory lists them, and the product links to other systems
        // (website, ...) shown in the directories.
        Schema::table('entities', function (Blueprint $table) {
            $table->string('subdomain', 63)->nullable()->unique()->after('slug');
            $table->boolean('is_listed')->default(false)->after('is_active');
            $table->foreignId('client_id')->nullable()->after('branding')->constrained('clients')->nullOnDelete();
        });

        $this->backfillTenantSubdomains();

        Schema::create('entity_links', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->string('kind', 20)->default('other');
            $table->string('name');
            $table->string('href');
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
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

        Schema::dropIfExists('entity_links');

        Schema::table('entities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('client_id');
            $table->dropUnique(['subdomain']);
            $table->dropColumn(['subdomain', 'is_listed']);
        });

        foreach (['site_visits', 'support_phones', 'interest_links', 'product_modules', 'clients', 'services'] as $name) {
            Schema::dropIfExists($name);
        }
    }

    /**
     * Entities with a tenant take the first label of the tenant's first domain,
     * which is already their AMS subdomain. Labels that are not valid DNS labels
     * or that another entity already took stay empty, to be set in Admin.
     */
    private function backfillTenantSubdomains(): void
    {
        $entities = DB::table('entities')->whereNotNull('tenant_id')->whereNull('subdomain')->orderBy('created_at')->get(['id', 'tenant_id']);

        foreach ($entities as $entity) {
            $domain = DB::table('domains')->where('tenant_id', $entity->tenant_id)->orderBy('id')->value('domain');
            $label = Str::lower(Str::before((string) $domain, '.'));

            if (preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $label) && DB::table('entities')->where('subdomain', $label)->doesntExist()) {
                DB::table('entities')->where('id', $entity->id)->update(['subdomain' => $label]);
            }
        }
    }
};
