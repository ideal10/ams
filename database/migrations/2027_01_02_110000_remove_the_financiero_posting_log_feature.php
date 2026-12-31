<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Forgets `financiero-posting-log`: every booking goes through the posting log.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('features')->where('name', 'financiero-posting-log')->delete();
    }

    public function down(): void {}
};
