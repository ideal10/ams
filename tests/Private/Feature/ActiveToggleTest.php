<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\FiscalUnit;
use App\Private\Models\Treasury\FiscalUnitRange;
use App\Private\Models\Treasury\FiscalUnitValue;
use App\Private\Models\Treasury\InterestRate;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\IncentiveDiscount;
use App\Private\Models\Treasury\PropertyTax\InterestDiscount;
use App\Private\Models\Treasury\PropertyTax\Statute;
use App\Private\Models\Treasury\PropertyType;
use Database\Factories\Private\Models\PrivateUserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class ActiveToggleTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PrivateUserFactory::new()->create();
    }

    /**
     * @return array<string, array{class-string}>
     */
    public static function activeStateModels(): array
    {
        return [
            'interest discount' => [InterestDiscount::class],
            'incentive discount' => [IncentiveDiscount::class],
            'statute' => [Statute::class],
            'concept' => [Concept::class],
            'interest rate' => [InterestRate::class],
            'fiscal unit' => [FiscalUnit::class],
            'fiscal unit range' => [FiscalUnitRange::class],
            'fiscal unit value' => [FiscalUnitValue::class],
            'property type' => [PropertyType::class],
        ];
    }

    #[DataProvider('activeStateModels')]
    public function test_every_active_state_model_accepts_is_active_through_mass_assignment(string $model): void
    {
        $this->assertTrue((new $model)->isFillable('is_active'));
    }

    public function test_guarded_active_state_models_keep_their_other_attributes_assignable(): void
    {
        $this->assertTrue((new Statute)->isFillable('name'));
    }

    public function test_an_interest_discount_can_be_deactivated_and_activated(): void
    {
        $discount = InterestDiscount::create(['value' => 10, 'applies_from_year' => 2026]);
        $this->assertEquals(1, $discount->fresh()->is_active);
        $route = route('private.treasury.property_tax_settings.interest_discounts.active_toggle', $discount);

        $this->actingAs($this->user, 'private')->patch($route)->assertRedirect();
        $this->assertEquals(0, $discount->fresh()->is_active);

        $this->actingAs($this->user, 'private')->patch($route)->assertRedirect();
        $this->assertEquals(1, $discount->fresh()->is_active);
    }

    public function test_an_incentive_discount_can_be_deactivated_and_activated(): void
    {
        $discount = IncentiveDiscount::create([
            'value' => 10,
            'applies_from_month' => 1,
            'applies_to_month' => 3,
            'applies_from_year' => 2026,
        ]);
        $this->assertEquals(1, $discount->fresh()->is_active);
        $route = route('private.treasury.property_tax_settings.incentive_discounts.active_toggle', $discount);

        $this->actingAs($this->user, 'private')->patch($route)->assertRedirect();
        $this->assertEquals(0, $discount->fresh()->is_active);

        $this->actingAs($this->user, 'private')->patch($route)->assertRedirect();
        $this->assertEquals(1, $discount->fresh()->is_active);
    }
}
