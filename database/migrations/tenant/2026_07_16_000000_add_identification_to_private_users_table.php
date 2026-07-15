<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('private_users', function (Blueprint $table) {
            $table->string('identification_type')->nullable()->after('name');
            $table->string('identification_number')->nullable()->after('identification_type');
        });
    }

    public function down(): void
    {
        Schema::table('private_users', function (Blueprint $table) {
            $table->dropColumn(['identification_type', 'identification_number']);
        });
    }
};
