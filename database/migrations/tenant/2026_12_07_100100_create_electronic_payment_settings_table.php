<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The entity's electronic payment gateway settings (eCollect, Wompi). They
 * used to live in the central `electronic_payment_settings` table, keyed by
 * `tenant_id`; the tenant database already belongs to one entity, so the key
 * is gone. Rows keep their central ids (see the `copy_central_settings_into_the_tenant_database` migration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('electronic_payment_settings', function (Blueprint $table) {
            $table->increments('id');
            $table->string('type');
            $table->boolean('is_active')->default(true);
            $table->json('settings');
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('electronic_payment_settings');
    }
};
