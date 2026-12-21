<?php

namespace Tests\Admin\Concerns;

use App\Services\Identity\SigningKey;

/**
 * Boots the application with the identity issuer on at
 * {@see self::issuerUrl()} (it lands dark, so phpunit.xml leaves it off).
 * Routes are registered while booting, so the variables are set before
 * `parent::setUp()` and restored afterwards. The signing key is generated
 * once per process.
 */
trait BootsWithTheIdentityIssuer
{
    private static ?string $issuerTestKey = null;

    /** @var array<string, array{env: mixed, server: mixed}> */
    private array $issuerEnvironmentBeforeTest = [];

    protected static function issuerUrl(): string
    {
        return 'http://accounts.test';
    }

    protected function setUp(): void
    {
        foreach (['IDENTITY_ISSUER_ENABLED' => 'true', 'IDENTITY_ISSUER_URL' => static::issuerUrl()] as $name => $value) {
            $this->issuerEnvironmentBeforeTest[$name] = ['env' => $_ENV[$name] ?? null, 'server' => $_SERVER[$name] ?? null];
            $_ENV[$name] = $_SERVER[$name] = $value;
        }

        parent::setUp();

        config(['identity.issuer.private_key' => self::$issuerTestKey ??= SigningKey::generatePem()]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        foreach ($this->issuerEnvironmentBeforeTest as $name => $before) {
            if ($before['env'] === null) {
                unset($_ENV[$name]);
            } else {
                $_ENV[$name] = $before['env'];
            }

            if ($before['server'] === null) {
                unset($_SERVER[$name]);
            } else {
                $_SERVER[$name] = $before['server'];
            }
        }
    }
}
