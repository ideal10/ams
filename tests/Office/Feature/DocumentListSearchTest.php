<?php

namespace Tests\Office\Feature;

use App\Office\Enums\Treasury\PropertyTax\ExemptionKind;
use App\Office\Models\OfficeUser;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\ClearanceCertificate;
use App\Office\Models\Treasury\PropertyTax\Exemption;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\PersuasiveInvoice;
use Database\Factories\Office\Models\OfficeUserFactory;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class DocumentListSearchTest extends TenantTestCase
{
    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = OfficeUserFactory::new()->create();
    }

    /**
     * @return array<string, array{string, string, class-string}>
     */
    public static function documentLists(): array
    {
        return [
            'invoices' => ['invoices', 'invoices', Invoice::class],
            'account statements' => ['account_statements', 'account_statements', AccountStatement::class],
            'authorized invoices' => ['authorized_invoices', 'authorizedInvoices', AuthorizedInvoice::class],
            'persuasive invoices' => ['persuasive_invoices', 'persuasiveInvoices', PersuasiveInvoice::class],
            'agreements' => ['agreements', 'agreements', Agreement::class],
            'forgiveness' => ['forgiveness', 'forgiveness', Forgiveness::class],
            'exemptions' => ['exemptions', 'exemptions', Exemption::class],
        ];
    }

    private function makeProperty(string $cadastralCode, string $ownerName, string $identification, string $address): Property
    {
        return PropertyFactory::new()
            ->state(['cadastral_code' => $cadastralCode, 'registration_number' => null])
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => $ownerName, 'identification_number' => $identification])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'address' => $address])
            ->create();
    }

    private function makeDocument(string $model, Property $property, int $consecutive): void
    {
        $model::create(array_merge([
            'property_id' => $property->id,
            'consecutive' => $consecutive,
        ], match ($model) {
            Invoice::class, AuthorizedInvoice::class, PersuasiveInvoice::class => ['years' => [2026], 'amount' => 1000, 'due_date' => now()->addMonth()],
            Agreement::class => ['years' => [2026], 'total_amount' => 1000, 'agreed_at' => now()],
            Exemption::class => ['kind' => ExemptionKind::EXONERATION],
            default => ['years' => [2026]],
        }));
    }

    /**
     * @return array<int, int>
     */
    private function search(string $route, string $prop, string $term): array
    {
        $listed = [];

        $this->actingAs($this->user, 'office')
            ->get(route("office.treasury.{$route}.index", ['search' => $term]))
            ->assertOk()
            ->assertInertia(function ($page) use (&$listed, $prop) {
                $listed = collect($page->toArray()['props'][$prop]['data'])->pluck('consecutive')->all();
            });

        return $listed;
    }

    #[DataProvider('documentLists')]
    public function test_it_filters_by_consecutive_cadastral_code_taxpayer_document_and_address(string $route, string $prop, string $model): void
    {
        $this->makeDocument($model, $this->makeProperty('11111', 'MARIA GOMEZ', '1001', 'Calle Uno 1'), 501);
        $this->makeDocument($model, $this->makeProperty('22222', 'PEDRO RAMIREZ', '2002', 'Carrera Dos 2'), 502);

        $this->assertEqualsCanonicalizing([501, 502], $this->search($route, $prop, ''));
        $this->assertSame([501], $this->search($route, $prop, '501'));
        $this->assertSame([502], $this->search($route, $prop, '22222'));
        $this->assertSame([501], $this->search($route, $prop, 'gomez'));
        $this->assertSame([502], $this->search($route, $prop, '2002'));
        $this->assertSame([501], $this->search($route, $prop, 'Calle Uno'));
        $this->assertSame([], $this->search($route, $prop, 'nothing matches this'));
    }

    public function test_clearance_certificates_are_filtered_the_same_way(): void
    {
        $first = $this->makeProperty('11111', 'MARIA GOMEZ', '1001', 'Calle Uno 1');
        $second = $this->makeProperty('22222', 'PEDRO RAMIREZ', '2002', 'Carrera Dos 2');
        ClearanceCertificate::create(['property_id' => $first->id, 'consecutive' => 501]);
        ClearanceCertificate::create(['property_id' => $second->id, 'consecutive' => 502]);

        $this->assertSame([501], $this->search('clearance_certificates', 'clearanceCertificates', 'gomez'));
        $this->assertSame([502], $this->search('clearance_certificates', 'clearanceCertificates', '22222'));
        $this->assertSame([501], $this->search('clearance_certificates', 'clearanceCertificates', '501'));
    }

    public function test_the_property_search_can_leave_owners_out_for_citizen_facing_pages(): void
    {
        $this->makeProperty('11111', 'MARIA GOMEZ', '1001', 'Calle Uno 1');

        $this->assertSame(1, Property::search('gomez')->count());
        $this->assertSame(0, Property::search('gomez', includeOwners: false)->count());
        $this->assertSame(1, Property::search('11111', includeOwners: false)->count());
    }

    public function test_the_search_is_grouped_so_it_does_not_escape_other_constraints(): void
    {
        $this->makeProperty('11111', 'MARIA GOMEZ', '1001', 'Calle Uno 1');
        $this->makeProperty('22222', 'PEDRO RAMIREZ', '2002', 'Carrera Dos 2');

        $this->assertSame(0, Property::where('cadastral_code', '22222')->search('gomez')->count());
    }
}
