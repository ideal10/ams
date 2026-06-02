<?php

namespace Tests\Private\Unit;

use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyOwner;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTaxAssessment;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Tests\TestCase;

class PropertyModelContractTest extends TestCase
{
    public function test_property_model_relationships_track_current_domain_names(): void
    {
        $property = new Property;

        $this->assertInstanceOf(PropertyRecord::class, $property->records()->getRelated());
        $this->assertInstanceOf(PropertyOwner::class, $property->owners()->getRelated());
        $this->assertInstanceOf(PropertyTaxAssessment::class, $property->assessments()->getRelated());
    }

    public function test_property_factory_makes_current_model(): void
    {
        $property = PropertyFactory::new()->make();

        $this->assertInstanceOf(Property::class, $property);
        $this->assertNotEmpty($property->cadastral_code);
    }
}
