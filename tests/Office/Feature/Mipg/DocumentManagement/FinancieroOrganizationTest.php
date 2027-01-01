<?php

namespace Tests\Office\Feature\Mipg\DocumentManagement;

use App\Office\Exceptions\Mipg\DocumentManagement\OrganizationUnavailable;
use App\Office\Services\Financiero\FinancieroOrganization;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\Office\Feature\Mipg\DocumentManagement\Concerns\FakesOrganization;
use Tests\TenantTestCase;

class FinancieroOrganizationTest extends TenantTestCase
{
    use FakesOrganization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableDocumentManagement();
    }

    public function test_the_organization_is_read_once_and_kept(): void
    {
        $organization = app(FinancieroOrganization::class);

        $this->assertSame([1, 2], array_column($organization->activeDependencies(), 'code'));
        $this->assertSame('ARCHIVADA', $organization->dependencyName(9));
        $this->assertSame([2], $organization->dependenciesOf('200'));
        $this->assertSame([], $organization->dependenciesOf('404'));
        $this->assertSame([], $organization->dependenciesOf(null));
        $this->assertSame('ANA PEREZ', $organization->personName('100'));
        Http::assertSentCount(1);
    }

    public function test_an_outage_is_an_error_and_not_an_empty_organization(): void
    {
        $this->financieroGoesDown();
        $organization = app(FinancieroOrganization::class);

        $this->assertFalse($organization->isAvailable());
        Http::assertSentCount(1);

        $this->expectException(OrganizationUnavailable::class);
        $organization->dependenciesOf('200');
    }

    /**
     * An old one redirects what it does not have to its home page.
     */
    public function test_a_financiero_without_the_endpoint_is_an_outage_too(): void
    {
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(status: 302, headers: ['Location' => '/'])]);

        $this->assertFalse(app(FinancieroOrganization::class)->isAvailable());
        Http::assertSentCount(1);
    }
}
