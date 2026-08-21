<?php

namespace Tests\Private\Feature\ICATax;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\ICATax\Concept;
use App\Private\Models\Treasury\ICATax\Declaration;
use App\Private\Models\Treasury\ICATax\EconomicActivity;
use App\Private\Models\Treasury\ICATax\Sanction;
use App\Private\Support\Money\MoneyFactory;
use Database\Factories\Private\Models\PrivateUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;

class DeclarationControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
    }

    public function test_store_persists_a_full_automatic_declaration(): void
    {
        $activity = EconomicActivity::create(['code' => '4711', 'name' => 'Comercio', 'rate' => 10, 'version' => 1]);
        $sanction = Sanction::create(['name' => 'Extemporaneidad', 'rate' => 5]);
        Concept::create(['type' => 'billboard', 'value' => 10, 'applies_from_year' => 2026]);

        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.ica_tax.declarations.store'), [
                'fiscal_year' => 2026,
                'taxpayer_identification_number' => '900123456',
                'calculation_mode' => 'automatic',
                'minimum_wage_floor' => 3000,
                'taxable_base' => [
                    'gross_income' => 1000000,
                ],
                'activities' => [
                    ['economic_activity_id' => $activity->id, 'income' => 1000000],
                ],
                'billboard_enabled' => true,
                'fire_department_enabled' => false,
                'discount_percentage' => 5,
                'discount_industria' => true,
                'sanctions' => [
                    ['sanction_id' => $sanction->id, 'value' => 500],
                ],
            ]);

        $response->assertSessionHasNoErrors();

        $this->assertSame(1, Declaration::count());
        $declaration = Declaration::first();
        $response->assertRedirect(route('private.treasury.ica_tax.declarations.show', $declaration));

        $this->assertSame('900123456', $declaration->taxpayer_identification_number);
        $this->assertSame('10000.00', MoneyFactory::toDecimalString($declaration->industria_tax_value));
        $this->assertSame('1000.00', MoneyFactory::toDecimalString($declaration->billboard_tax_value));
        $this->assertSame(1, $declaration->activityDetails()->count());
        $this->assertSame(1, $declaration->sanctions()->count());
        $this->assertNotNull($declaration->taxableBase);
    }

    public function test_store_uses_the_most_recent_applicable_concept_rate_when_multiple_years_overlap(): void
    {
        // Both rows are open-ended (applies_to_year null, same as
        // ImportICACatalogs leaves them), so a plain inYearRange() match for
        // fiscal_year=2026 returns both — the fix must pick the 2026 row
        // (value=10), not the older 2025 row (value=8).
        $activity = EconomicActivity::create(['code' => '4711', 'name' => 'Comercio', 'rate' => 10, 'version' => 1]);
        Concept::create(['type' => 'billboard', 'value' => 2, 'applies_from_year' => 2025]);
        Concept::create(['type' => 'billboard', 'value' => 10, 'applies_from_year' => 2026]);

        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.ica_tax.declarations.store'), [
                'fiscal_year' => 2026,
                'taxpayer_identification_number' => '900123456',
                'calculation_mode' => 'automatic',
                'minimum_wage_floor' => 3000,
                'taxable_base' => ['gross_income' => 1000000],
                'activities' => [
                    ['economic_activity_id' => $activity->id, 'income' => 1000000],
                ],
                'billboard_enabled' => true,
                'fire_department_enabled' => false,
            ]);

        $response->assertSessionHasNoErrors();

        $declaration = Declaration::first();
        $this->assertSame('1000.00', MoneyFactory::toDecimalString($declaration->billboard_tax_value));
    }

    public function test_store_persists_a_manual_declaration_without_taxable_base_or_activities(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.ica_tax.declarations.store'), [
                'fiscal_year' => 2026,
                'taxpayer_identification_number' => '900999999',
                'calculation_mode' => 'manual',
                'minimum_wage_floor' => 3000,
                'manual_values' => [
                    'industria_value' => 20000,
                ],
            ]);

        $response->assertSessionHasNoErrors();

        $declaration = Declaration::first();
        $this->assertSame('20000.00', MoneyFactory::toDecimalString($declaration->industria_tax_value));
        $this->assertSame(0, $declaration->activityDetails()->count());
        $this->assertNull($declaration->taxableBase);
    }

    public function test_store_requires_taxable_base_when_automatic(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.ica_tax.declarations.store'), [
                'fiscal_year' => 2026,
                'taxpayer_identification_number' => '900123456',
                'calculation_mode' => 'automatic',
                'minimum_wage_floor' => 3000,
            ]);

        $response->assertSessionHasErrors(['taxable_base', 'activities']);
        $this->assertSame(0, Declaration::count());
    }

    public function test_create_prefills_minimum_wage_floor_from_financiero_bridge(): void
    {
        Http::fake(['*' => Http::response(['ica_minimum_wage_floor' => 3450000.0])]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.ica_tax.declarations.create'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/ica-tax/declarations/Create')
            ->where('minimumWageFloor', 3450000)
        );
    }

    public function test_create_degrades_to_null_minimum_wage_floor_when_financiero_is_unreachable(): void
    {
        Http::fake(['*' => Http::response([], 500)]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.ica_tax.declarations.create'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/ica-tax/declarations/Create')
            ->where('minimumWageFloor', null)
        );
    }

    public function test_index_filters_by_fiscal_year_and_taxpayer(): void
    {
        Declaration::create(['fiscal_year' => 2025, 'taxpayer_identification_number' => '111', 'calculation_mode' => 'manual']);
        Declaration::create(['fiscal_year' => 2026, 'taxpayer_identification_number' => '222', 'calculation_mode' => 'manual']);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.ica_tax.declarations.index', ['year' => 2026]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/ica-tax/declarations/Index')
            ->has('declarations.data', 1)
        );
    }

    public function test_show_loads_relations(): void
    {
        $activity = EconomicActivity::create(['code' => '4711', 'name' => 'Comercio', 'rate' => 10, 'version' => 1]);
        $sanction = Sanction::create(['name' => 'Extemporaneidad', 'rate' => 5]);

        $declaration = Declaration::create([
            'fiscal_year' => 2026,
            'taxpayer_identification_number' => '900123456',
            'calculation_mode' => 'automatic',
        ]);
        $declaration->taxableBase()->create(['gross_income' => 1000000, 'taxable_base' => 1000000]);
        $declaration->activityDetails()->create(['income' => 1000000, 'rate' => 10, 'value' => 10000, 'economic_activity_id' => $activity->id]);
        $declaration->sanctions()->create(['value' => 500, 'sanction_id' => $sanction->id]);

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.ica_tax.declarations.show', $declaration));

        $response->assertOk();
        // Eloquent snake-cases relation keys on serialization (taxableBase() ->
        // 'taxable_base', activityDetails() -> 'activity_details') even though
        // the PHP relation methods are camelCase — the frontend must read the
        // snake_case keys. Assert on them explicitly so a regression here
        // (a blank "Base Gravable"/"Actividades Gravadas" section) fails loudly.
        $response->assertInertia(fn ($page) => $page
            ->component('treasury/ica-tax/declarations/Show')
            ->where('declaration.id', $declaration->id)
            ->where('declaration.taxable_base.gross_income', '1000000.00')
            ->has('declaration.activity_details', 1)
            ->where('declaration.activity_details.0.economic_activity.code', '4711')
            ->has('declaration.sanctions', 1)
        );
    }
}
