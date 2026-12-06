<?php

namespace Tests\Counter\Feature;

use App\Counter\Models\CounterUser;
use Illuminate\Support\Facades\Schema;
use Tests\TenantTestCase;

class RenamePublicUsersToCounterUsersMigrationTest extends TenantTestCase
{
    private function migration(): object
    {
        return require database_path('migrations/tenant/2026_12_06_070721_rename_public_users_to_counter_users.php');
    }

    public function test_migrated_schema_uses_counter_user_names(): void
    {
        $this->assertTrue(Schema::hasTable('counter_users'));
        $this->assertFalse(Schema::hasTable('public_users'));
        $this->assertContains('counter_users_email_unique', array_column(Schema::getIndexes('counter_users'), 'name'));
    }

    public function test_down_and_up_keep_the_users(): void
    {
        $user = CounterUser::factory()->create();
        $migration = $this->migration();

        $migration->down();

        $this->assertTrue(Schema::hasTable('public_users'));
        $this->assertFalse(Schema::hasTable('counter_users'));
        $this->assertContains('public_users_email_unique', array_column(Schema::getIndexes('public_users'), 'name'));

        $migration->up();

        $this->assertTrue(CounterUser::whereKey($user->id)->exists());
    }
}
