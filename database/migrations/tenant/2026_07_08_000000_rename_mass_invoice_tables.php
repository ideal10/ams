<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('property_tax_mass_invoice_generations', 'property_tax_persuasive_invoice_generations');
    }

    public function down(): void
    {
        Schema::rename('property_tax_persuasive_invoice_generations', 'property_tax_mass_invoice_generations');
    }
};
