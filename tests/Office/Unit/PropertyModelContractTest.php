<?php

namespace Tests\Office\Unit;

use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyOwner;
use App\Office\Models\Treasury\PropertyRecord;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\ClearanceCertificate;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\ConceptCap;
use App\Office\Models\Treasury\PropertyTax\ConceptRate;
use App\Office\Models\Treasury\PropertyTax\ConceptRateFilter;
use App\Office\Models\Treasury\PropertyTax\EconomicDestination;
use App\Office\Models\Treasury\PropertyTax\Forgiveness;
use App\Office\Models\Treasury\PropertyTax\IncentiveDiscount;
use App\Office\Models\Treasury\PropertyTax\InterestDiscount;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Models\Treasury\PropertyTax\MassAccountStatementGeneration;
use App\Office\Models\Treasury\PropertyTax\Statute;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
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
