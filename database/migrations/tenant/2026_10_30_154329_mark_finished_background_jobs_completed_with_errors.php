<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Background jobs that finished with some failed rows now end as
 * `completed_with_errors`. Before, IGAC imports reported those as `completed`
 * and mass generations as `failed`, even though their output was written.
 * A mass generation only gets a file once its run finished, so `failed` with
 * a file means it finished with errors rather than crashed.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('property_data_import_results')
            ->where('status', 'completed')
            ->whereExists(fn ($query) => $query
                ->from('property_data_import_result_details')
                ->whereColumn('property_data_import_result_details.import_result_id', 'property_data_import_results.id')
                ->whereNotNull('property_data_import_result_details.exception'))
            ->update(['status' => 'completed_with_errors']);

        DB::table('property_tax_mass_account_statement_generations')
            ->where('state', 'failed')
            ->whereNotNull('path')
            ->update(['state' => 'completed_with_errors']);

        DB::table('property_tax_persuasive_invoice_generations')
            ->where('state', 'failed')
            ->whereNotNull('folder')
            ->update(['state' => 'completed_with_errors']);
    }

    public function down(): void
    {
        DB::table('property_data_import_results')
            ->where('status', 'completed_with_errors')
            ->update(['status' => 'completed']);

        DB::table('property_tax_mass_account_statement_generations')
            ->where('state', 'completed_with_errors')
            ->update(['state' => 'failed']);

        DB::table('property_tax_persuasive_invoice_generations')
            ->where('state', 'completed_with_errors')
            ->update(['state' => 'failed']);
    }
};
