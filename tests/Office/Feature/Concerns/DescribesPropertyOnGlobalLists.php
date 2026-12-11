<?php

namespace Tests\Office\Feature\Concerns;

use App\Office\Models\Treasury\Property;
use Database\Factories\Office\Models\Treasury\PropertyFactory;
use Inertia\Testing\AssertableInertia;

/**
 * The global Treasury document lists describe each row's property the way the
 * invoices list does: cadastral code, main owner and address of the latest record.
 */
trait DescribesPropertyOnGlobalLists
{
    /**
     * A property with an older record and owner, so the assertions prove the
     * list shows the latest ones.
     */
    protected function makeDescribedProperty(): Property
    {
        return PropertyFactory::new()
            ->state(['cadastral_code' => '000100020003000400050006'])
            ->hasOwners(1, fn () => ['fiscal_year' => 2025, 'is_main' => true, 'name' => 'PROPIETARIO ANTERIOR', 'identification_number' => '111'])
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true, 'name' => 'ANA TORRES', 'identification_number' => '900100'])
            ->hasRecords(1, fn () => ['fiscal_year' => 2025, 'address' => 'Direccion Anterior 1'])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'address' => 'Calle Descriptiva 10'])
            ->create();
    }

    protected function assertDescribesProperty(AssertableInertia $page, string $path): AssertableInertia
    {
        return $page
            ->where("{$path}.cadastral_code", '000100020003000400050006')
            ->where("{$path}.latest_main_owner.name", 'ANA TORRES')
            ->where("{$path}.latest_main_owner.identification_number", '900100')
            ->where("{$path}.latest_record.address", 'Calle Descriptiva 10');
    }
}
