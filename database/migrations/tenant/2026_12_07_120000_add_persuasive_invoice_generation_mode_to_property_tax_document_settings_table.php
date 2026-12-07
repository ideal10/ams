<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How the tenant issues persuasive invoices: `mass` (generation runs),
 * `manual` (one property at a time) or `both`. The mode decides which of the
 * two ways staff can use and which invoices the public "Notificaciones
 * jurídicas" page publishes.
 *
 * Existing tenants get the mode their invoices show they already use, so
 * neither way disappears for a tenant that relies on it; a tenant with manual
 * invoices but no settings row gets one holding its mode.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_tax_document_settings', function (Blueprint $table) {
            $table->string('persuasive_invoice_generation_mode', 10)->default('mass')->after('notification_text');
        });

        $mode = $this->modeInUse();

        if ($mode === 'mass') {
            return;
        }

        if (DB::table('property_tax_document_settings')->exists()) {
            DB::table('property_tax_document_settings')->update(['persuasive_invoice_generation_mode' => $mode]);

            return;
        }

        DB::table('property_tax_document_settings')->insert([
            'persuasive_invoice_generation_mode' => $mode,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('property_tax_document_settings', function (Blueprint $table) {
            $table->dropColumn('persuasive_invoice_generation_mode');
        });
    }

    private function modeInUse(): string
    {
        $invoices = DB::table('property_tax_persuasive_invoices');
        $hasManual = (clone $invoices)->whereNull('persuasive_invoice_generation_id')->exists();
        $hasMass = (clone $invoices)->whereNotNull('persuasive_invoice_generation_id')->exists();

        return match (true) {
            $hasManual && $hasMass => 'both',
            $hasManual => 'manual',
            default => 'mass',
        };
    }
};
