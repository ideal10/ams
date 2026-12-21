<?php

namespace Tests\Admin\Concerns;

/**
 * Boots the application as production does before the Site cutover: no
 * `APP_SITE_DOMAINS` (phpunit.xml serves the Site on the test hosts). Routes
 * are registered while booting, so the variable is cleared before
 * `parent::setUp()` and restored afterwards.
 */
trait BootsWithTheSiteDark
{
    /** @var array{env: mixed, server: mixed} */
    private array $siteDomainsBeforeTest;

    protected function setUp(): void
    {
        $this->siteDomainsBeforeTest = ['env' => $_ENV['APP_SITE_DOMAINS'] ?? null, 'server' => $_SERVER['APP_SITE_DOMAINS'] ?? null];
        $_ENV['APP_SITE_DOMAINS'] = $_SERVER['APP_SITE_DOMAINS'] = '';

        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        if ($this->siteDomainsBeforeTest['env'] === null) {
            unset($_ENV['APP_SITE_DOMAINS']);
        } else {
            $_ENV['APP_SITE_DOMAINS'] = $this->siteDomainsBeforeTest['env'];
        }

        if ($this->siteDomainsBeforeTest['server'] === null) {
            unset($_SERVER['APP_SITE_DOMAINS']);
        } else {
            $_SERVER['APP_SITE_DOMAINS'] = $this->siteDomainsBeforeTest['server'];
        }
    }
}
