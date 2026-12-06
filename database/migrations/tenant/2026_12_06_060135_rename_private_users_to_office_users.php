<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Renames the Office staff user table and the columns that point at it,
 * following the Private → Office portal rename. Foreign keys that only
 * reference the table (`created_by`, `applied_by`, …) follow the table rename.
 */
return new class extends Migration
{
    /**
     * @var list<string>
     */
    private const array USER_COLUMN_TABLES = [
        'property_tax_agreement_payments',
        'property_tax_payment_receipts',
        'payroll_sheets',
    ];

    public function up(): void
    {
        Schema::rename('private_users', 'office_users');

        Schema::table('office_users', function (Blueprint $table) {
            $table->renameIndex('private_users_username_unique', 'office_users_username_unique');
        });

        foreach (self::USER_COLUMN_TABLES as $tableName) {
            $this->renameUserColumn($tableName, from: 'private_user_id', to: 'office_user_id');
        }
    }

    public function down(): void
    {
        foreach (self::USER_COLUMN_TABLES as $tableName) {
            $this->renameUserColumn($tableName, from: 'office_user_id', to: 'private_user_id');
        }

        Schema::table('office_users', function (Blueprint $table) {
            $table->renameIndex('office_users_username_unique', 'private_users_username_unique');
        });

        Schema::rename('office_users', 'private_users');
    }

    /**
     * Renames a user column and its foreign key index. The users table is
     * always named `office_users` while this runs, in both directions.
     */
    private function renameUserColumn(string $tableName, string $from, string $to): void
    {
        Schema::table($tableName, function (Blueprint $table) use ($tableName, $from, $to) {
            $table->dropForeign([$from]);
            $table->renameIndex("{$tableName}_{$from}_foreign", "{$tableName}_{$to}_foreign");
            $table->renameColumn($from, $to);
        });

        Schema::table($tableName, function (Blueprint $table) use ($to) {
            $table->foreign($to)->references('id')->on('office_users')->nullOnDelete()->cascadeOnUpdate();
        });
    }
};
