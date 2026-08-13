<?php

namespace Tests\Private\Unit;

use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyOwner;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Private\Models\Treasury\PropertyTax\ClearanceCertificate;
use App\Private\Models\Treasury\PropertyTax\Concept;
use App\Private\Models\Treasury\PropertyTax\ConceptCap;
use App\Private\Models\Treasury\PropertyTax\ConceptRate;
use App\Private\Models\Treasury\PropertyTax\ConceptRateFilter;
use App\Private\Models\Treasury\PropertyTax\EconomicDestination;
use App\Private\Models\Treasury\PropertyTax\Forgiveness;
use App\Private\Models\Treasury\PropertyTax\IncentiveDiscount;
use App\Private\Models\Treasury\PropertyTax\InterestDiscount;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Database\Eloquent\Model;
use Tests\TestCase;

class PropertyModelContractTest extends TestCase
{
    public function test_property_model_relationships_track_current_domain_names(): void
    {
        $property = new Property;

        $this->assertInstanceOf(PropertyRecord::class, $property->records()->getRelated());
        $this->assertInstanceOf(PropertyOwner::class, $property->owners()->getRelated());
        $this->assertInstanceOf(Assessment::class, $property->assessments()->getRelated());
    }

    public function test_property_factory_makes_current_model(): void
    {
        $property = PropertyFactory::new()->make();

        $this->assertInstanceOf(Property::class, $property);
        $this->assertNotEmpty($property->cadastral_code);
    }

    public function test_property_tax_models_use_property_tax_table_names(): void
    {
        $models = [
            AccountStatement::class => 'property_tax_account_statements',
            Assessment::class => 'property_tax_assessments',
            AssessmentDetail::class => 'property_tax_assessment_details',
            ClearanceCertificate::class => 'property_tax_clearance_certificates',
            EconomicDestination::class => 'property_tax_economic_destinations',
            Forgiveness::class => 'property_tax_forgiveness',
            IncentiveDiscount::class => 'property_tax_incentive_discounts',
            InterestDiscount::class => 'property_tax_interest_discounts',
            Invoice::class => 'property_tax_invoices',
            MassAccountStatementGeneration::class => 'property_tax_mass_account_statement_generations',
            ElectronicPayment::class => 'electronic_payments',
            Concept::class => 'property_tax_concepts',
            ConceptRate::class => 'property_tax_concept_rates',
            ConceptCap::class => 'property_tax_concept_caps',
            ConceptRateFilter::class => 'property_tax_concept_rate_filters',
            Statute::class => 'property_tax_statutes',
        ];

        foreach ($models as $model_class => $table) {
            /** @var Model $model */
            $model = new $model_class;

            $this->assertSame($table, $model->getTable(), $model_class);
        }
    }
}
