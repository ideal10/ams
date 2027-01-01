<?php

namespace Tests\Office\Feature\PropertyMutation;

use App\Office\Enums\Treasury\PropertyMutationIssueSeverity;
use App\Office\Enums\Treasury\PropertyMutationOperation;
use App\Office\Models\Treasury\PropertyMutation\PropertyMutation;
use App\Office\Models\Treasury\PropertyRecord;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Services\Treasury\PropertyMutation\PropertyMutationValidation;
use App\Office\Services\Treasury\PropertyMutation\PropertyMutationValidator;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use Database\Factories\Office\Models\Treasury\PropertyRecordFactory;
use Illuminate\Support\Carbon;
use Tests\Office\Feature\Concerns\MakesBillableProperty;
use Tests\Office\Feature\PropertyMutation\Concerns\BuildsPropertyMutations;
use Tests\TenantTestCase;

class PropertyMutationValidatorTest extends TenantTestCase
{
    use BuildsPropertyMutations, MakesBillableProperty;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-02-01'));
    }

    private function validate(PropertyMutation $mutation): PropertyMutationValidation
    {
        return app(PropertyMutationValidator::class)->validate($mutation);
    }

    public function test_an_unchanged_replacement_raises_no_issues(): void
    {
        $this->makeProperty();

        $validation = $this->validate($this->makeDraft());

        $this->assertSame([], $this->issueCodes($validation));
        $this->assertNotNull(array_values($validation->fingerprints)[0]['record_id']);
    }

    public function test_reports_missing_document_and_lines(): void
    {
        $validation = $this->validate($this->makeDraft([], ['document_path' => null]));

        $this->assertSame(['missing_document', 'no_lines'], $this->issueCodes($validation));
    }

    public function test_requires_exactly_25_characters_on_inscribed_codes_only(): void
    {
        $inscribe = fn (string $code) => $this->issueCodes($this->validate($this->makeDraft([
            ['operation' => PropertyMutationOperation::INSCRIBE, 'cadastral_code' => $code],
        ])), PropertyMutationIssueSeverity::ERROR);

        $this->assertContains('invalid_cadastral_code', $inscribe(substr(self::CODE, 0, 24)));
        $this->assertContains('invalid_cadastral_code', $inscribe(self::CODE.'1'));
        $this->assertNotContains('invalid_cadastral_code', $inscribe(self::CODE));
    }

    public function test_reports_malformed_lines_and_missing_record(): void
    {
        $validation = $this->validate($this->makeDraft([
            ['operation' => PropertyMutationOperation::CANCEL, 'cadastral_code' => '12AB', 'fiscal_year' => 2030],
        ]));

        $this->assertEqualsCanonicalizing(
            ['fiscal_year_out_of_range', 'record_not_found'],
            $this->issueCodes($validation, PropertyMutationIssueSeverity::ERROR),
        );
    }

    public function test_next_year_is_still_out_of_range_on_the_last_evening_of_the_year(): void
    {
        // 23:30 in Bogotá on December 31st, already next year in UTC.
        Carbon::setTestNow(Carbon::parse('2027-01-01 04:30:00'));

        $codes = fn (int $year): array => $this->issueCodes($this->validate($this->makeDraft([
            ['operation' => PropertyMutationOperation::CANCEL, 'fiscal_year' => $year],
        ])), PropertyMutationIssueSeverity::ERROR);

        $this->assertContains('fiscal_year_out_of_range', $codes(2027));
        $this->assertNotContains('fiscal_year_out_of_range', $codes(2026));
    }

    public function test_reports_duplicate_lines(): void
    {
        $this->makeProperty();

        $validation = $this->validate($this->makeDraft([...$this->replacement(), ['operation' => PropertyMutationOperation::INSCRIBE]]));

        $this->assertSame(['duplicate_line'], $this->issueCodes($validation, PropertyMutationIssueSeverity::ERROR));
        $this->assertStringContainsString('Línea 3', $validation->errors()[0]->message());
    }

    public function test_inscribing_over_an_existing_record_requires_a_cancel_line_for_the_same_year(): void
    {
        $this->makeProperty();

        $this->assertSame(['record_already_exists'], $this->issueCodes(
            $this->validate($this->makeDraft([['operation' => PropertyMutationOperation::INSCRIBE]])),
            PropertyMutationIssueSeverity::ERROR,
        ));

        $newProperty = $this->validate($this->makeDraft([[
            'operation' => PropertyMutationOperation::INSCRIBE,
            'cadastral_code' => '0100000000010001000000999',
        ]]));

        $this->assertSame(['property_will_be_created'], $this->issueCodes($newProperty));
    }

    public function test_reports_incomplete_inscriptions(): void
    {
        $this->makeProperty();

        $validation = $this->validate($this->makeDraft($this->replacement(
            ['address' => '', 'appraisal_value' => '0', 'built_area' => -1, 'owners' => []],
        )));

        $this->assertEqualsCanonicalizing(
            ['missing_inscribe_values', 'invalid_appraisal_value', 'negative_area', 'owners_missing'],
            $this->issueCodes($validation, PropertyMutationIssueSeverity::ERROR),
        );
    }

    public function test_reports_inconsistent_owners(): void
    {
        $this->makeProperty();

        $validation = $this->validate($this->makeDraft($this->replacement([
            'owners' => [
                ['order' => 1, 'is_main' => true],
                ['order' => 1, 'is_main' => true, 'name' => ''],
            ],
        ])));

        $this->assertEqualsCanonicalizing(
            ['owners_duplicate_order', 'owners_main_count', 'owner_incomplete'],
            $this->issueCodes($validation, PropertyMutationIssueSeverity::ERROR),
        );
    }

    public function test_warns_about_status_that_will_be_carried_over(): void
    {
        $property = $this->makeProperty(['paid_at' => '2026-01-15', 'settled_at' => '2026-01-20']);
        // An older version of the same year: the newest one is what gets carried over.
        PropertyRecordFactory::new()->create(['property_id' => $property->id, 'fiscal_year' => self::YEAR, 'created_at' => '2025-01-01']);

        $validation = $this->validate($this->makeDraft());

        $this->assertEqualsCanonicalizing(
            ['multiple_live_records', 'record_paid', 'record_settled'],
            $this->issueCodes($validation, PropertyMutationIssueSeverity::WARNING),
        );
        $this->assertFalse($validation->hasErrors());
    }

    public function test_warns_about_pending_invoices_and_live_agreements(): void
    {
        $property = $this->makeBillablePropertyForYears([self::YEAR]);
        $property->cadastral_code = self::CODE;
        $property->save();

        $invoice = app(PropertyTaxDocumentGenerationService::class)->generateAndPersistInvoiceForProperty(
            property: $property,
            interest_enabled: false,
        );
        Agreement::create([
            'property_id' => $property->id,
            'consecutive' => 1,
            'total_amount' => 1000,
            'years' => [self::YEAR],
            'agreed_at' => now(),
        ]);

        $validation = $this->validate($this->makeDraft($this->replacement([
            'appraisal_value' => '10000.00',
            'owners' => [['identification_number' => $property->owners()->first()->identification_number]],
        ])));

        $this->assertContains('pending_invoice', $this->issueCodes($validation));
        $this->assertContains('active_agreement', $this->issueCodes($validation));
        $this->assertStringContainsString("#{$invoice->consecutive}", collect($validation->warnings())->firstWhere('code', 'pending_invoice')->message());
    }

    public function test_warns_about_a_dropped_rate_and_main_owner_changes(): void
    {
        $this->makeProperty(['rate_per_mille' => 8]);

        $validation = $this->validate($this->makeDraft($this->replacement([
            'owners' => [['identification_number' => '2000000002']],
        ])));

        $this->assertEqualsCanonicalizing(
            ['rate_per_mille_reset', 'main_owner_changes'],
            $this->issueCodes($validation, PropertyMutationIssueSeverity::WARNING),
        );
        $this->assertNotContains('rate_per_mille_reset', $this->issueCodes(
            $this->validate($this->makeDraft($this->replacement(['rate_per_mille' => '8']))),
        ));
    }

    public function test_warns_about_cancel_only_lines_and_other_drafts(): void
    {
        $this->makeProperty();
        $other = $this->makeDraft();

        $validation = $this->validate($this->makeDraft([['operation' => PropertyMutationOperation::CANCEL]]));

        $this->assertEqualsCanonicalizing(
            ['cancel_without_inscribe', 'line_in_other_draft'],
            $this->issueCodes($validation),
        );
        $this->assertStringContainsString("#{$other->consecutive}", $validation->warnings()[1]->message());
    }

    public function test_trashed_properties_cannot_be_cancelled_but_can_be_reinscribed(): void
    {
        $property = $this->makeProperty();
        PropertyRecord::query()->where('property_id', $property->id)->delete();
        $property->delete();

        $this->assertSame(['property_trashed'], $this->issueCodes(
            $this->validate($this->makeDraft()),
            PropertyMutationIssueSeverity::ERROR,
        ));
        $this->assertContains('property_will_be_restored', $this->issueCodes(
            $this->validate($this->makeDraft([['operation' => PropertyMutationOperation::INSCRIBE]])),
        ));
    }

    public function test_validate_and_store_persists_issues_and_fingerprints(): void
    {
        $property = $this->makeProperty(['paid_at' => '2026-01-15']);
        $draft = $this->makeDraft([...$this->replacement(), ['operation' => PropertyMutationOperation::CANCEL, 'cadastral_code' => 'X']]);

        app(PropertyMutationValidator::class)->validateAndStore($draft);

        $draft->refresh()->load('issues', 'lines');
        $this->assertNotNull($draft->validated_at);
        $this->assertSame(
            ['record_paid', 'record_not_found', 'cancel_without_inscribe'],
            $draft->issues->pluck('code')->all(),
        );
        $this->assertSame($property->records()->first()->id, $draft->lines[0]->expected_record_id);
        $this->assertNull($draft->lines[2]->expected_record_id);
        $this->assertStringContainsString('vigencia está pagada', $draft->issues[0]->message);
    }
}
