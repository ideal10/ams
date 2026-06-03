<?php

namespace Tests\Private\Unit;

use App\Private\Models\FinancieroUser;
use Tests\TestCase;

class FinancieroUserModelTest extends TestCase
{
    public function test_financiero_user_model_matches_legacy_user_table_contract(): void
    {
        $user = new FinancieroUser;

        $this->assertSame('financiero', $user->getConnectionName());
        $this->assertSame('usuarios', $user->getTable());
        $this->assertSame('id_usu', $user->getKeyName());
        $this->assertSame('string', $user->getKeyType());
        $this->assertFalse($user->getIncrementing());
        $this->assertFalse($user->usesTimestamps());
        $this->assertSame([], $user->getGuarded());
        $this->assertContains('pass_usu', $user->getHidden());
    }
}
