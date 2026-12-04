<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the persuasive invoice opens with the treasurer's title ("La
 * Tesorera Municipal del Municipio de …") instead of the tenant's entity
 * ("La Secretaría de Hacienda del Municipio de …"), and the article ("La" or
 * "El", by default) that goes before that title. Off keeps the entity.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_tax_document_settings', function (Blueprint $table) {
            $table->string('treasurer_title_article', 2)->default('El')->after('treasurer_title');
            $table->boolean('issuer_uses_treasurer_title')->default(false)->after('treasurer_title_article');
        });
    }

    public function down(): void
    {
        Schema::table('property_tax_document_settings', function (Blueprint $table) {
            $table->dropColumn(['treasurer_title_article', 'issuer_uses_treasurer_title']);
        });
    }
};
