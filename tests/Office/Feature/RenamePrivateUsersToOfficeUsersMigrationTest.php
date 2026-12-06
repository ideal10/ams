<?php

namespace Tests\Office\Feature;

use App\Office\Models\OfficeUser;
use Illuminate\Support\Facades\Schema;
use Tests\TenantTestCase;

class RenamePrivateUsersToOfficeUsersMigrationTest extends TenantTestCase
{
    /**
     * @var list<string>
     */
    private const array USER_COLUMN_TABLES = [
        'property_tax_agreement_payments',
        'property_tax_payment_receipts',
        'payroll_sheets',
    ];

    private function migration(): object
    {
        return require database_path('migrations/tenant/2026_12_06_060135_rename_private_users_to_office_users.php');
    }

    /**
     * @return list<string>
     */
    private function foreignKeyColumns(string $table): array
    {
        return collect(Schema::getForeignKeys($table))
            ->filter(fn (array $key): bool => $key['foreign_table'] === 'office_users' || $key['foreign_table'] === 'private_users')
            ->flatMap(fn (array $key): array => $key['columns'])
            ->values()
            ->all();
    }

    public function test_migrated_schema_uses_office_user_names(): void
    {
        $this->assertTrue(Schema::hasTable('office_users'));
        $this->assertFalse(Schema::hasTable('private_users'));
        $this->assertContains('office_users_username_unique', array_column(Schema::getIndexes('office_users'), 'name'));

        foreach (self::USER_COLUMN_TABLES as $table) {
            $this->assertTrue(Schema::hasColumn($table, 'office_user_id'), $table);
            $this->assertFalse(Schema::hasColumn($table, 'private_user_id'), $table);
            $this->assertContains('office_user_id', $this->foreignKeyColumns($table), $table);
        }
    }

    public function test_down_and_up_keep_the_users(): void
    {
        $user = OfficeUser::factory()->create();
        $migration = $this->migration();

        $migration->down();

        $this->assertTrue(Schema::hasTable('private_users'));
        $this->assertFalse(Schema::hasTable('office_users'));
        foreach (self::USER_COLUMN_TABLES as $table) {
            $this->assertContains('private_user_id', $this->foreignKeyColumns($table), $table);
        }

        $migration->up();

        $this->assertTrue(OfficeUser::whereKey($user->id)->exists());
        foreach (self::USER_COLUMN_TABLES as $table) {
            $this->assertContains('office_user_id', $this->foreignKeyColumns($table), $table);
        }
    }
}
