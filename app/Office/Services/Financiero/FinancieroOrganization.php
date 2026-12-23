<?php

namespace App\Office\Services\Financiero;

use App\Enums\TenantFeature;
use App\Office\Exceptions\Mipg\DocumentManagement\OrganizationUnavailable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;
use UnexpectedValueException;

/**
 * The entity's dependencies and who works in them, read live from Financiero
 * (`api/organization.php`, in its `main` line) and kept for a few minutes.
 * AMS stores no catalogue of its own.
 *
 * An outage throws `OrganizationUnavailable`; it is never an empty
 * organization. It is remembered for a moment too, so a page does not wait
 * for the timeout once per question.
 *
 * @phpstan-type Dependency array{code: int, name: string, is_active: bool}
 * @phpstan-type Employee array{identification_number: string, name: string, position: string, dependency_code: int}
 */
class FinancieroOrganization
{
    public const CACHE_KEY = 'financiero.organization';

    private const SECONDS = 300;

    private const OUTAGE_SECONDS = 20;

    public function __construct(private FinancieroApiClient $client) {}

    /**
     * Every dependency; the inactive ones still name old files.
     *
     * @return list<Dependency>
     */
    public function dependencies(): array
    {
        return $this->read()['dependencies'];
    }

    /**
     * @return list<Dependency>
     */
    public function activeDependencies(): array
    {
        return array_values(array_filter($this->dependencies(), fn (array $dependency): bool => $dependency['is_active']));
    }

    public function dependencyName(int $code): ?string
    {
        return array_column($this->dependencies(), 'name', 'code')[$code] ?? null;
    }

    /**
     * One row per active position.
     *
     * @return list<Employee>
     */
    public function employees(): array
    {
        return $this->read()['employees'];
    }

    /**
     * Each person once, by name.
     *
     * @return array<string, string> identification number => name
     */
    public function people(): array
    {
        $people = [];

        foreach ($this->employees() as $employee) {
            $people[(string) $employee['identification_number']] = $employee['name'];
        }

        return $people;
    }

    public function personName(string $identificationNumber): ?string
    {
        return $this->people()[$identificationNumber] ?? null;
    }

    /**
     * The dependencies somebody works in.
     *
     * @return list<int>
     */
    public function dependenciesOf(?string $identificationNumber): array
    {
        if (blank($identificationNumber)) {
            return [];
        }

        return array_values(array_unique(array_column(
            array_filter($this->employees(), fn (array $employee): bool => $employee['identification_number'] === (string) $identificationNumber),
            'dependency_code',
        )));
    }

    public function isAvailable(): bool
    {
        try {
            $this->read();

            return true;
        } catch (OrganizationUnavailable) {
            return false;
        }
    }

    /**
     * @return array{dependencies: list<Dependency>, employees: list<Employee>}
     *
     * @throws OrganizationUnavailable
     */
    private function read(): array
    {
        // A Financiero on its `master` line does not have the endpoint.
        if (! TenantFeature::FinancieroMainLine->active()) {
            throw new OrganizationUnavailable;
        }

        $cached = Cache::get(self::CACHE_KEY);

        if ($cached === false) {
            throw new OrganizationUnavailable;
        }

        if (is_array($cached)) {
            return $cached;
        }

        try {
            $answer = $this->client->get('/organization');

            if (! is_array($answer['dependencies'] ?? null) || ! is_array($answer['employees'] ?? null)) {
                throw new UnexpectedValueException('The organization came back without its lists.');
            }
        } catch (Throwable $e) {
            Log::warning('Financiero organization unavailable: '.$e->getMessage());
            Cache::put(self::CACHE_KEY, false, self::OUTAGE_SECONDS);

            throw new OrganizationUnavailable($e);
        }

        $organization = [
            'dependencies' => array_values(array_map(fn (array $row): array => [
                'code' => (int) $row['code'], 'name' => (string) $row['name'], 'is_active' => (bool) $row['is_active'],
            ], $answer['dependencies'])),
            'employees' => array_values(array_map(fn (array $row): array => [
                'identification_number' => (string) $row['identification_number'], 'name' => (string) $row['name'],
                'position' => (string) $row['position'], 'dependency_code' => (int) $row['dependency_code'],
            ], $answer['employees'])),
        ];
        Cache::put(self::CACHE_KEY, $organization, self::SECONDS);

        return $organization;
    }
}
