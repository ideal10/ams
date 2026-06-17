<?php

namespace Tests\Public\Unit;

use App\Private\Models\Treasury\PropertyOwner;
use App\Shared\Contracts\HasPiiFields;
use App\Shared\Enums\PiiMaskType;
use App\Shared\Services\PiiRedactor;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class PiiRedactorTest extends TestCase
{
    private function makeRedactor(bool $active = false): PiiRedactor
    {
        $redactor = new PiiRedactor;
        if ($active) {
            $redactor->startRedacting();
        }

        return $redactor;
    }

    public function test_full_mask_replaces_entire_value(): void
    {
        $redactor = $this->makeRedactor();

        $this->assertSame('***', $redactor->mask('12345678', PiiMaskType::FULL));
    }

    public function test_partial_end_shows_last_four_characters(): void
    {
        $redactor = $this->makeRedactor();

        $this->assertSame('***-5678', $redactor->mask('12345678', PiiMaskType::PARTIAL_END));
    }

    public function test_partial_start_shows_first_three_characters(): void
    {
        $redactor = $this->makeRedactor();

        $this->assertSame('JOS***', $redactor->mask('JOSEPH', PiiMaskType::PARTIAL_START));
    }

    public function test_model_pii_fields_are_redacted_when_active(): void
    {
        $redactor = $this->makeRedactor(active: true);

        $owner = new PropertyOwner([
            'name' => 'John Doe',
            'identification_number' => '123456789',
        ]);

        /** @var PropertyOwner $redacted */
        $redacted = $redactor->redact($owner);

        $this->assertSame('Joh***', $redacted->name);
        $this->assertSame('***-6789', $redacted->identification_number);
    }

    public function test_model_pii_fields_are_not_redacted_when_inactive(): void
    {
        $redactor = $this->makeRedactor(active: false);

        $owner = new PropertyOwner([
            'name' => 'John Doe',
            'identification_number' => '123456789',
        ]);

        /** @var PropertyOwner $result */
        $result = $redactor->redact($owner);

        $this->assertSame('John Doe', $result->name);
        $this->assertSame('123456789', $result->identification_number);
    }

    public function test_collection_items_are_traversed_and_redacted(): void
    {
        $redactor = $this->makeRedactor(active: true);

        $owners = collect([
            new PropertyOwner(['name' => 'Alice Smith', 'identification_number' => '111222333']),
            new PropertyOwner(['name' => 'Bob Jones', 'identification_number' => '444555666']),
        ]);

        /** @var Collection<PropertyOwner> $redacted */
        $redacted = $redactor->redact($owners);

        $this->assertSame('Ali***', $redacted->get(0)->name);
        $this->assertSame('Bob***', $redacted->get(1)->name);
        $this->assertSame('***-2333', $redacted->get(0)->identification_number);
    }

    public function test_redacted_model_is_a_clone_not_the_original(): void
    {
        $redactor = $this->makeRedactor(active: true);

        $owner = new PropertyOwner([
            'name' => 'Original Name',
            'identification_number' => '987654321',
        ]);

        $redacted = $redactor->redact($owner);

        $this->assertNotSame($owner, $redacted);
        $this->assertSame('Original Name', $owner->name);
    }

    public function test_property_owner_implements_has_pii_fields(): void
    {
        $this->assertInstanceOf(HasPiiFields::class, new PropertyOwner);
    }
}
