<?php

namespace Tests\Admin\Unit;

use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * What the production containers of docker/deploy rely on, which no other test
 * starts.
 */
class DeploymentStackTest extends TestCase
{
    public function test_docker_waits_for_every_program_to_stop(): void
    {
        // supervisord stops one program after another, 10 seconds each unless told.
        $needed = array_sum(array_map(
            fn (array $program): int => (int) ($program['stopwaitsecs'] ?? 10),
            $this->programs(),
        ));
        $services = Yaml::parseFile(base_path('docker/deploy/compose.yaml'))['services'];

        foreach (['app', 'schedule'] as $service) {
            $this->assertGreaterThanOrEqual($needed, (int) ($services[$service]['stop_grace_period'] ?? 10), $service);
        }
    }

    public function test_programs_keep_starting_while_their_services_come_back(): void
    {
        foreach ($this->programs() as $name => $program) {
            $this->assertSame('100', $program['startretries'] ?? null, $name);
        }
    }

    public function test_only_the_app_node_restarts_by_itself(): void
    {
        $services = Yaml::parseFile(base_path('docker/deploy/compose.yaml'))['services'];

        $this->assertSame('unless-stopped', $services['app']['restart'] ?? null);
        $this->assertArrayNotHasKey('restart', $services['schedule'], 'A failed migration would run again in a loop.');
    }

    public function test_the_app_node_renders_the_site_on_the_server(): void
    {
        $this->assertSame('php artisan inertia:start-ssr', $this->programs()['program:ssr']['command'] ?? null);
    }

    /**
     * @return array<string, array{array<string, string>, bool}>
     */
    public static function hosts(): array
    {
        return [
            'no Site domain' => [['APP_DOMAIN' => 'ideal.test'], false],
            'empty Site domain' => [['APP_DOMAIN' => 'ideal.test', 'APP_SITE_DOMAINS' => ''], false],
            'a central domain' => [['APP_DOMAIN' => 'ideal.test, ams.test', 'APP_SITE_DOMAINS' => 'ams.test'], true],
            'an admin domain' => [['APP_DOMAIN' => 'ideal.test,ams.test', 'APP_ADMIN_DOMAINS' => 'ideal.test', 'APP_SITE_DOMAINS' => 'ideal.test'], true],
            'empty admin domains' => [['APP_DOMAIN' => 'ideal.test', 'APP_ADMIN_DOMAINS' => '', 'APP_SITE_DOMAINS' => 'ideal.test'], true],
            'a domain without Admin' => [['APP_DOMAIN' => 'ideal.test,ams.test', 'APP_ADMIN_DOMAINS' => 'ideal.test', 'APP_SITE_DOMAINS' => 'ams.test'], false],
        ];
    }

    /**
     * @param  array<string, string>  $hosts
     */
    #[DataProvider('hosts')]
    public function test_the_app_node_stops_with_a_reason_when_no_admin_domain_serves_the_site(array $hosts, bool $starts): void
    {
        $this->assertStringContainsString(
            'sh /entrypoints/require-site-domain.sh',
            file_get_contents(base_path('docker/deploy/entrypoints/app-node.sh')),
        );

        $result = Process::env([
            'APP_DOMAIN' => false,
            'APP_ADMIN_DOMAINS' => false,
            'APP_SITE_DOMAINS' => false,
            ...$hosts,
        ])->run(['sh', base_path('docker/deploy/entrypoints/require-site-domain.sh')]);

        $this->assertSame($starts, $result->successful());
        $this->assertSame(! $starts, str_contains($result->errorOutput(), 'APP_SITE_DOMAINS'));
    }

    public function test_the_reference_stack_passes_what_each_host_and_cookie_needs(): void
    {
        $environment = Yaml::parseFile(base_path('docker/deploy/compose.yaml'))['services']['app']['environment'];

        $this->assertArrayHasKey('APP_SITE_DOMAINS', $environment);
        $this->assertSame('${FINANCIERO_APP_HOST:-}', $environment['FINANCIERO_APP_HOST'] ?? null);
        $this->assertSame('${FINANCIERO_APP_SCHEME:-https}', $environment['FINANCIERO_APP_SCHEME'] ?? null);
        $this->assertSame('${FINANCIERO_APP_PORT:-443}', $environment['FINANCIERO_APP_PORT'] ?? null);
        $this->assertSame('${SESSION_SAME_SITE:-none}', $environment['SESSION_SAME_SITE'] ?? null);
        $this->assertArrayNotHasKey('SESSION_DOMAIN', $environment);
    }

    public function test_the_reference_stack_passes_every_issuer_setting(): void
    {
        $services = Yaml::parseFile(base_path('docker/deploy/compose.yaml'))['services'];
        preg_match_all("/env\('(IDENTITY_[A-Z_]+)'/", (string) file_get_contents(config_path('identity.php')), $read);

        foreach (['app', 'schedule'] as $service) {
            foreach ($read[1] as $variable) {
                $this->assertArrayHasKey($variable, $services[$service]['environment'], $service);
            }

            // Zero would expire every code and token at once.
            $this->assertSame('${IDENTITY_CODE_TTL:-60}', $services[$service]['environment']['IDENTITY_CODE_TTL']);
            $this->assertSame('${IDENTITY_TOKEN_TTL:-3600}', $services[$service]['environment']['IDENTITY_TOKEN_TTL']);
        }
    }

    /**
     * An orchestrator hands an unset variable over as an empty one.
     */
    public function test_empty_host_lists_mean_every_central_domain(): void
    {
        foreach (['APP_ADMIN_DOMAINS', 'APP_SUBDOMAIN_TENANCY_DOMAINS'] as $variable) {
            $_SERVER[$variable] = $_ENV[$variable] = '';
            putenv("{$variable}=");
        }

        try {
            $tenancy = require config_path('tenancy.php');
        } finally {
            foreach (['APP_ADMIN_DOMAINS', 'APP_SUBDOMAIN_TENANCY_DOMAINS'] as $variable) {
                unset($_SERVER[$variable], $_ENV[$variable]);
                putenv($variable);
            }
        }

        $this->assertNull($tenancy['admin_domains']);
        $this->assertNull($tenancy['subdomain_tenancy_domains']);
    }

    /**
     * The programs supervisord runs on an app node, by their section name.
     *
     * @return array<string, array<string, string>>
     */
    private function programs(): array
    {
        $sections = parse_ini_file(base_path('docker/deploy/supervisord.conf'), true, INI_SCANNER_RAW);

        return array_filter(
            $sections,
            fn (string $section): bool => str_starts_with($section, 'program:'),
            ARRAY_FILTER_USE_KEY,
        );
    }
}
