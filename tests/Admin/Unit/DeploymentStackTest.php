<?php

namespace Tests\Admin\Unit;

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
