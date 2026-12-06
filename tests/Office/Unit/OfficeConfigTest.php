<?php

namespace Tests\Office\Unit;

use App\Office\Enums\Authorization\RoleName;
use Tests\TestCase;

class OfficeConfigTest extends TestCase
{
    private const array VARIABLES = ['OFFICE_EMBED_DEFAULT_ROLE', 'PRIVATE_EMBED_DEFAULT_ROLE'];

    protected function tearDown(): void
    {
        foreach (self::VARIABLES as $variable) {
            unset($_SERVER[$variable], $_ENV[$variable]);
            putenv($variable);
        }

        parent::tearDown();
    }

    private function setVariable(string $name, string $value): void
    {
        $_SERVER[$name] = $_ENV[$name] = $value;
        putenv("{$name}={$value}");
    }

    /**
     * @return array{embed_default_role: string}
     */
    private function config(): array
    {
        return require config_path('office.php');
    }

    public function test_embed_default_role_defaults_to_super_admin(): void
    {
        $this->assertSame(RoleName::SuperAdmin->value, $this->config()['embed_default_role']);
    }

    public function test_embed_default_role_reads_the_office_variable_first(): void
    {
        $this->setVariable('OFFICE_EMBED_DEFAULT_ROLE', 'auditor');
        $this->setVariable('PRIVATE_EMBED_DEFAULT_ROLE', 'treasurer');

        $this->assertSame('auditor', $this->config()['embed_default_role']);
    }

    public function test_embed_default_role_falls_back_to_the_pre_rename_variable(): void
    {
        $this->setVariable('PRIVATE_EMBED_DEFAULT_ROLE', 'treasurer');

        $this->assertSame('treasurer', $this->config()['embed_default_role']);
    }
}
