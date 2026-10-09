<?php

namespace Tests\Private\Feature;

use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyRecord;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyRecordFactory;
use Illuminate\Support\Carbon;
use Tests\TenantTestCase;

class PropertyRecordVersionSelectionTest extends TenantTestCase
{
    private function record(Property $property, int $year, string $createdAt, string $updatedAt, float $appraisal): PropertyRecord
    {
        return PropertyRecordFactory::new()->create([
            'property_id' => $property->id,
            'fiscal_year' => $year,
            'appraisal_value' => $appraisal,
            'created_at' => Carbon::parse($createdAt),
            'updated_at' => Carbon::parse($updatedAt),
        ]);
    }

    /**
     * @return array<int, float>
     */
    private function chosenAppraisalsByYear(Property $property): array
    {
        return $property->records()->newestVersionFirst()->get()->unique('fiscal_year')
            ->mapWithKeys(fn (PropertyRecord $record) => [$record->fiscal_year => (float) $record->appraisal_value->getAmount() / 100])
            ->all();
    }

    public function test_the_version_created_last_is_used_for_a_fiscal_year(): void
    {
        $property = PropertyFactory::new()->create();
        $this->record($property, 2025, '2025-01-10 10:00:00', '2025-01-10 10:00:00', 1000);
        $this->record($property, 2025, '2025-06-01 10:00:00', '2025-06-01 10:00:00', 2000);
        $this->record($property, 2026, '2026-01-10 10:00:00', '2026-01-10 10:00:00', 3000);

        $this->assertSame([2025 => 2000.0, 2026 => 3000.0], $this->chosenAppraisalsByYear($property));
    }

    public function test_the_latest_update_breaks_a_tie_on_creation_time(): void
    {
        $property = PropertyFactory::new()->create();
        $this->record($property, 2025, '2025-03-01 00:00:00', '2025-03-02 00:00:00', 1000);
        $this->record($property, 2025, '2025-03-01 00:00:00', '2025-09-02 00:00:00', 2000);
        $this->record($property, 2025, '2025-03-01 00:00:00', '2025-05-02 00:00:00', 3000);

        $this->assertSame([2025 => 2000.0], $this->chosenAppraisalsByYear($property));
    }
}
