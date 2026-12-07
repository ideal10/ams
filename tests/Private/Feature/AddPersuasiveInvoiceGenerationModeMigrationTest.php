<?php

namespace Tests\Private\Feature;

use App\Private\Enums\Treasury\PropertyTax\PersuasiveInvoiceGenerationMode;
use App\Private\Models\Treasury\PropertyTax\DocumentSetting;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoiceGeneration;
use Database\Factories\Private\Models\Treasury\PropertyFactory;
use Database\Factories\Private\Models\Treasury\PropertyTax\DocumentSettingFactory;
use Tests\TenantTestCase;

class AddPersuasiveInvoiceGenerationModeMigrationTest extends TenantTestCase
{
    private function rerunMigration(): void
    {
        $migration = require database_path('migrations/tenant/2026_12_07_120000_add_persuasive_invoice_generation_mode_to_property_tax_document_settings_table.php');

        $migration->down();
        $migration->up();
    }

    private function invoice(int $consecutive, bool $mass): void
    {
        PersuasiveInvoice::create([
            'property_id' => PropertyFactory::new()->create()->id,
            'persuasive_invoice_generation_id' => $mass ? PersuasiveInvoiceGeneration::create([])->id : null,
            'consecutive' => $consecutive,
            'amount' => 1000,
            'years' => [2026],
            'due_date' => now()->addMonth(),
        ]);
    }

    private function mode(): PersuasiveInvoiceGenerationMode
    {
        return DocumentSetting::current()->persuasiveInvoiceGenerationMode();
    }

    public function test_a_tenant_with_only_mass_invoices_keeps_mass_generation(): void
    {
        DocumentSettingFactory::new()->create();
        $this->invoice(1, mass: true);

        $this->rerunMigration();

        $this->assertSame(PersuasiveInvoiceGenerationMode::MASS, $this->mode());
    }

    public function test_a_tenant_with_only_manual_invoices_gets_manual_generation(): void
    {
        DocumentSettingFactory::new()->create();
        $this->invoice(1, mass: false);

        $this->rerunMigration();

        $this->assertSame(PersuasiveInvoiceGenerationMode::MANUAL, $this->mode());
    }

    public function test_a_tenant_with_both_kinds_of_invoices_gets_both(): void
    {
        DocumentSettingFactory::new()->create();
        $this->invoice(1, mass: true);
        $this->invoice(2, mass: false);

        $this->rerunMigration();

        $this->assertSame(PersuasiveInvoiceGenerationMode::BOTH, $this->mode());
    }

    public function test_a_tenant_without_settings_but_with_manual_invoices_gets_a_settings_row(): void
    {
        $this->invoice(1, mass: false);

        $this->rerunMigration();

        $this->assertSame(1, DocumentSetting::count());
        $this->assertSame(PersuasiveInvoiceGenerationMode::MANUAL, $this->mode());
    }

    public function test_a_tenant_without_settings_or_manual_invoices_gets_no_settings_row(): void
    {
        $this->rerunMigration();

        $this->assertSame(0, DocumentSetting::count());
        $this->assertSame(PersuasiveInvoiceGenerationMode::MASS, $this->mode());
    }
}
