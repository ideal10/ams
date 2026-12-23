<?php

namespace App\Office\Services\Mipg;

use App\Office\Exceptions\Mipg\DocumentManagement\OrganizationUnavailable;
use App\Office\Exceptions\Mipg\UnknownInOrganization;
use App\Office\Services\Financiero\FinancieroOrganization;

/**
 * The names of the dependency and of the person a record is given, read from
 * Financiero. What the record already had is kept as it was written, so a
 * person who left does not stop an unrelated change.
 */
final readonly class OrganizationNames
{
    public function __construct(private FinancieroOrganization $organization) {}

    /**
     * @param  array{dependency_code: int|null, dependency_name: string, owner_identification: string, owner_name: string}|null  $current
     * @return array{dependency_code: int|null, dependency_name: string, owner_identification: string, owner_name: string}
     *
     * @throws UnknownInOrganization
     * @throws OrganizationUnavailable
     */
    public function resolve(?int $dependency, string $person, ?array $current = null): array
    {
        return [
            'dependency_code' => $dependency,
            'dependency_name' => match (true) {
                $dependency === null => '',
                $dependency === ($current['dependency_code'] ?? null) => $current['dependency_name'],
                default => $this->organization->dependencyName($dependency) ?? throw new UnknownInOrganization('dependency'),
            },
            'owner_identification' => $person,
            'owner_name' => $this->person($person, $current['owner_identification'] ?? '', $current['owner_name'] ?? ''),
        ];
    }

    /**
     * @throws UnknownInOrganization
     * @throws OrganizationUnavailable
     */
    public function person(string $document, string $currentDocument = '', string $currentName = ''): string
    {
        return match (true) {
            $document === '' => '',
            $document === $currentDocument => $currentName,
            default => $this->organization->personName($document) ?? throw new UnknownInOrganization('person'),
        };
    }

    /**
     * For a form to pick from; empty when Financiero does not answer.
     *
     * @return list<array{code: int, name: string}>
     */
    public function dependencyOptions(): array
    {
        try {
            return array_map(fn (array $dependency): array => ['code' => $dependency['code'], 'name' => $dependency['name']], $this->organization->activeDependencies());
        } catch (OrganizationUnavailable) {
            return [];
        }
    }
}
