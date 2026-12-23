<?php

namespace Tests\Office\Feature\DocumentManagement\Concerns;

use App\Enums\TenantFeature;
use App\Office\Enums\Authorization\Permission;
use App\Office\Models\OfficeUser;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * A tenant with document management on, and the organization its Financiero
 * answers: ANA (100) in DESPACHO, LUIS (200) in HACIENDA, EVA (300) in
 * HACIENDA, and an old dependency nobody works in.
 */
trait FakesOrganization
{
    /** Whether the faked Financiero answers. */
    protected bool $financieroAnswers = true;

    protected function enableDocumentManagement(): void
    {
        $this->enableTenantFeatures(TenantFeature::DocumentManagement, TenantFeature::FinancieroMainLine);
        $this->tenant->update(['financiero_api_token' => 'token']);
        Cache::flush();
        Http::preventStrayRequests();
        $answer = fn (mixed $body) => $this->financieroAnswers ? Http::response($body) : Http::response(['error' => 'It could not be read.'], 500);
        Http::fake([
            '*/organization' => fn () => $answer($this->organization()),
            '*/terceros-search*' => fn () => $answer([['identification_number' => '900', 'name' => 'MARIA LOPEZ', 'is_active' => true]]),
            // 900 is the only third party.
            '*/terceros-records*' => fn (Request $request) => $answer(['items' => str_contains(urldecode($request->url()), '=900') ? [['identification_number' => '900', 'name' => 'MARIA LOPEZ', 'is_active' => true]] : []]),
        ]);
    }

    protected function financieroGoesDown(): void
    {
        $this->financieroAnswers = false;
        Cache::flush();
    }

    /**
     * @return array<string, mixed>
     */
    protected function organization(): array
    {
        return [
            'dependencies' => [
                ['code' => 1, 'name' => 'DESPACHO', 'is_active' => true],
                ['code' => 2, 'name' => 'HACIENDA', 'is_active' => true],
                ['code' => 9, 'name' => 'ARCHIVADA', 'is_active' => false],
            ],
            'employees' => [
                ['identification_number' => '100', 'name' => 'ANA PEREZ', 'position' => 'Alcalde', 'dependency_code' => 1],
                ['identification_number' => '200', 'name' => 'LUIS DIAZ', 'position' => 'Tesorero', 'dependency_code' => 2],
                ['identification_number' => '300', 'name' => 'EVA RUIZ', 'position' => 'Auxiliar', 'dependency_code' => 2],
            ],
        ];
    }

    /**
     * Staff that may do everything in the module but keep the archive.
     */
    protected function clerk(?string $document = '200'): OfficeUser
    {
        $permissions = array_filter(Permission::cases(), fn (Permission $permission): bool => $permission->module() === 'document_management' && $permission !== Permission::ArchiveKeep);

        return OfficeUserFactory::new()->withPermissions(...$permissions)->create(['identification_number' => $document]);
    }

    protected function keeper(?string $document = null): OfficeUser
    {
        return OfficeUserFactory::new()->withPermissions(...array_filter(Permission::cases(), fn (Permission $permission): bool => $permission->module() === 'document_management'))
            ->create(['identification_number' => $document]);
    }
}
