<?php

namespace Tests\Admin\Unit;

use App\Enums\TenantFeature;
use Tests\TestCase;

/**
 * What the Admin's feature screens read from `TenantFeature`: the features
 * each one needs or goes with, and whether it is forced off.
 */
class TenantFeatureTest extends TestCase
{
    public function test_requirements_and_recommendations_name_other_features(): void
    {
        foreach (TenantFeature::cases() as $feature) {
            foreach ([...$feature->requires(), ...$feature->recommends()] as $other) {
                $this->assertInstanceOf(TenantFeature::class, $other);
                $this->assertNotSame($feature, $other, "{$feature->value} names itself");
            }

            $this->assertSame([], array_intersect(
                array_column($feature->requires(), 'value'),
                array_column($feature->recommends(), 'value'),
            ), "{$feature->value} both requires and recommends a feature");
        }
    }

    public function test_only_ica_tax_needs_other_features(): void
    {
        foreach (TenantFeature::cases() as $feature) {
            if ($feature !== TenantFeature::IcaTax) {
                $this->assertSame([], $feature->requires(), $feature->value);
            }
        }

        $this->assertSame([TenantFeature::Parties, TenantFeature::TreasuryLedger], TenantFeature::IcaTax->requires());
    }

    public function test_options_describe_every_feature_in_order(): void
    {
        config(['features.force_off' => [TenantFeature::CounterRestyle->value]]);

        $options = TenantFeature::options();

        $this->assertSame(array_column(TenantFeature::cases(), 'value'), array_column($options, 'value'));
        $this->assertSame([
            'value' => 'counter-restyle',
            'label' => TenantFeature::CounterRestyle->label(),
            'forcedOff' => true,
            'requires' => [],
            'recommends' => [],
        ], $options[array_search('counter-restyle', array_column($options, 'value'), true)]);
        $this->assertFalse(TenantFeature::TenantSettings->forcedOff());
    }
}
