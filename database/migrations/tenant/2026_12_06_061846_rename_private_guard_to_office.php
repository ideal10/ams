<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Moves the Office staff roles and permissions from the pre-rename `private`
 * guard to the `office` guard, following the Private → Office portal rename.
 */
return new class extends Migration
{
    /**
     * @var list<string>
     */
    private const array TABLES = ['roles', 'permissions'];

    public function up(): void
    {
        $this->renameGuard(from: 'private', to: 'office');
    }

    public function down(): void
    {
        $this->renameGuard(from: 'office', to: 'private');
    }

    private function renameGuard(string $from, string $to): void
    {
        foreach (self::TABLES as $table) {
            DB::table($table)->where('guard_name', $from)->update(['guard_name' => $to]);
        }
    }
};
