<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Forgets `financiero-main-line`: AMS now asks each Financiero what it can
 * take (`BridgeHealth`) instead of being told by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('features')->where('name', 'financiero-main-line')->delete();
    }

    public function down(): void {}
};
