<?php

namespace Tests\Private\Feature;

use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\PropertyTax\PersuasiveNotice;
use App\Private\Models\Treasury\PropertyTax\RateSetting;
use App\Private\Models\Treasury\PropertyTax\Statute;
use Carbon\Carbon;
use Database\Factories\Private\Models\PrivateUserFactory;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpWord\IOFactory;
use Tests\TenantTestCase;

class PersuasiveNoticeControllerTest extends TenantTestCase
{
    use RefreshDatabase;

    private PrivateUser $user;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-02-01'));
        $this->user = PrivateUserFactory::new()->create();

        $statute = Statute::create(['name' => 'Test statute', 'applies_from_year' => 2026, 'interest_start_year' => 2027]);
        RateSetting::create([
            'type' => 'property', 'value' => 10, 'divisor' => 1000,
            'has_incentive_discount' => false, 'has_interest' => false, 'has_interest_discount' => false,
            'statute_id' => $statute->id,
        ]);
    }

    private function makeProperty()
    {
        return PropertyFactory::new()
            ->hasOwners(1, fn () => ['fiscal_year' => 2026, 'is_main' => true])
            ->hasRecords(1, fn () => ['fiscal_year' => 2026, 'appraisal_value' => 10000])
            ->create();
    }

    public function test_store_creates_notice_with_selected_years(): void
    {
        $property = $this->makeProperty();

        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.persuasive_notices.store', $property), [
                'years' => [2026],
                'notice_date' => '2026-01-15',
            ]);

        $notice = PersuasiveNotice::firstOrFail();
        $response->assertRedirect(route('private.treasury.properties.persuasive_notices.show', [$property, $notice]));
        $this->assertEquals([2026], $notice->years);
        $this->assertEquals('2026-01-15', $notice->notice_date->toDateString());
    }

    public function test_store_requires_years_and_notice_date(): void
    {
        $property = $this->makeProperty();

        $response = $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.persuasive_notices.store', $property), []);

        $response->assertSessionHasErrors(['years', 'notice_date']);
    }

    public function test_global_index_renders(): void
    {
        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.persuasive_notices.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('treasury/persuasive-notices/Index'));
    }

    public function test_word_export_returns_docx_response(): void
    {
        $property = $this->makeProperty();

        $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.persuasive_notices.store', $property), [
                'years' => [2026],
                'notice_date' => '2026-01-15',
            ]);

        $notice = PersuasiveNotice::firstOrFail();

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.persuasive_notices.word', [$property, $notice]));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        $response->assertDownload("factura-persuasiva-{$notice->consecutive}.docx");

        // A .docx file is a ZIP archive: check the signature and that PhpWord can read it back.
        $contents = $response->streamedContent ?? $response->getContent();
        $this->assertStringStartsWith('PK', $contents);

        $temporary = tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($temporary, $contents);
        $document = IOFactory::load($temporary);
        unlink($temporary);

        $this->assertNotEmpty($document->getSections());
    }

    public function test_download_renders_v01_style_pdf(): void
    {
        $property = $this->makeProperty();

        $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.persuasive_notices.store', $property), [
                'years' => [2026],
                'notice_date' => '2026-01-15',
            ]);

        $notice = PersuasiveNotice::firstOrFail();

        $response = $this->actingAs($this->user, 'private')
            ->get(route('private.treasury.properties.persuasive_notices.download', [$property, $notice]));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_destroy_force_deletes(): void
    {
        $property = $this->makeProperty();

        $this->actingAs($this->user, 'private')
            ->post(route('private.treasury.properties.persuasive_notices.store', $property), [
                'years' => [2026],
                'notice_date' => '2026-01-15',
            ]);

        $notice = PersuasiveNotice::firstOrFail();

        $this->actingAs($this->user, 'private')
            ->delete(route('private.treasury.properties.persuasive_notices.destroy', [$property, $notice]));

        $this->assertDatabaseMissing('property_tax_persuasive_notices', ['id' => $notice->id]);
    }
}
