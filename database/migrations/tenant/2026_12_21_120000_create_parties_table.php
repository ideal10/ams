<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The entity's people and organizations, one row per identification number:
 * a copy of Financiero's `terceros` for the fields both share (Financiero
 * holds the primary copy), plus what only AMS keeps. Property owners keep
 * their yearly name and identification and point at their party; so do
 * taxpayer accounts. Additive: with the `parties` feature off nothing writes
 * here, and every link stays null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parties', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('identification_type');
            $table->string('identification_number')->unique();
            $table->string('verification_digit', 1)->nullable();
            $table->string('person_type');
            $table->string('name');
            $table->string('first_name')->nullable();
            $table->string('middle_name')->nullable();
            $table->string('first_surname')->nullable();
            $table->string('second_surname')->nullable();
            $table->string('business_name')->nullable();
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('mobile_phone')->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->string('department_code', 10)->nullable();
            $table->string('municipality_code', 10)->nullable();
            $table->string('tax_regime')->nullable();
            $table->boolean('is_taxpayer')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('financiero_id')->nullable();
            $table->timestamp('financiero_linked_at')->nullable();
            $table->char('financiero_fingerprint', 64)->nullable();
            $table->timestamp('financiero_synced_at')->nullable();
            $table->timestamps();

            $table->index('name');
        });

        Schema::table('property_owners', function (Blueprint $table) {
            $table->foreignUlid('party_id')->nullable()->after('identification_number')
                ->constrained('parties')->cascadeOnUpdate()->nullOnDelete();
            $table->string('party_link_issue')->nullable()->after('party_id');
        });

        Schema::table('taxpayer_accounts', function (Blueprint $table) {
            $table->foreignUlid('party_id')->nullable()->after('taxpayer_identification')
                ->constrained('parties')->cascadeOnUpdate()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('taxpayer_accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('party_id');
        });

        Schema::table('property_owners', function (Blueprint $table) {
            $table->dropConstrainedForeignId('party_id');
            $table->dropColumn('party_link_issue');
        });

        Schema::dropIfExists('parties');
    }
};
