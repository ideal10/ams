<?php

namespace Tests\Office\Feature;

use App\Office\Models\PrivateUser;
use App\Office\Models\Treasury\FiscalUnit;
use App\Office\Models\Treasury\FiscalUnitRange;
use App\Office\Models\Treasury\FiscalUnitValue;
use App\Office\Models\Treasury\InterestRate;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\IncentiveDiscount;
use App\Office\Models\Treasury\PropertyTax\InterestDiscount;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Models\Treasury\PropertyType;
use Database\Factories\Office\Models\PrivateUserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TenantTestCase;

class ActiveToggleTest extends TenantTestCase
{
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
        $route = route('office.treasury.property_tax_settings.interest_discounts.active_toggle', $discount);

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
        $route = route('office.treasury.property_tax_settings.incentive_discounts.active_toggle', $discount);

        $this->actingAs($this->user, 'private')->patch($route)->assertRedirect();
        $this->assertEquals(0, $discount->fresh()->is_active);

        $this->actingAs($this->user, 'private')->patch($route)->assertRedirect();
        $this->assertEquals(1, $discount->fresh()->is_active);
    }
}
