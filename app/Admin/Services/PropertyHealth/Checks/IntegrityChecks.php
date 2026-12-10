<?php

namespace App\Admin\Services\PropertyHealth\Checks;

use App\Admin\Services\PropertyHealth\PropertyCheck;
use App\Admin\Services\PropertyHealth\Severity;
use App\Admin\Services\PropertyHealth\SqlCheck;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Checks on how the property tables relate to what hangs off them.
 */
class IntegrityChecks
{
    /** Tax documents that belong to a property. */
    public const DOCUMENT_TABLES = [
        'property_tax_invoices',
        'property_tax_authorized_invoices',
        'property_tax_account_statements',
        'property_tax_agreements',
        'property_tax_persuasive_invoices',
        'property_tax_clearance_certificates',
        'property_tax_forgiveness',
        'property_tax_exemptions',
    ];

    /**
     * @return list<PropertyCheck>
     */
    public static function all(): array
    {
        return [
            new SqlCheck(
                'integrity.documents-without-property', 'integrity', Severity::Warning, 'Documents with no property',
                [
                    'what' => 'Live invoices, statements, agreements and other tax documents whose property link is empty.',
                    'why' => 'The link is set to empty when a property is deleted for real. The document then cannot be traced to its land.',
                    'today' => 'The document still exists and can be paid, but its property pages and history do not list it.',
                    'safe_to_ignore' => 'No, if the document is still collectable.',
                ],
                ['consecutive' => 'Consecutive'],
                'documents',
                function () {
                    $queries = array_map(
                        fn (string $table) => DB::table($table)->whereNull('property_id')->whereNull('deleted_at')
                            ->selectRaw("CONCAT(?, ':', id) as subject_id, ? as subject_type, consecutive", [$table, $table]),
                        self::DOCUMENT_TABLES,
                    );
                    $union = array_shift($queries);

                    foreach ($queries as $query) {
                        $union->unionAll($query);
                    }

                    return $union;
                },
            ),

            new SqlCheck(
                'integrity.assessments-without-record', 'integrity', Severity::Warning, 'Assessments whose record is gone',
                [
                    'what' => 'Live assessments whose property record is deleted or missing.',
                    'why' => 'An assessment is a calculation made from a record. If the record was cancelled and not replaced, the assessment no longer describes anything.',
                    'today' => 'The assessment can still sit inside an unpaid invoice that is shown to the citizen.',
                    'safe_to_ignore' => 'Yes, when a new record for the year was inscribed and the old assessment is only history.',
                ],
                ['record_id' => 'Record', 'fiscal_year' => 'Fiscal year', 'created_at' => 'Created'],
                'property_tax_assessments',
                fn () => DB::table('property_tax_assessments as a')
                    ->whereNull('a.deleted_at')
                    ->whereNotExists(fn (Builder $records) => $records->from('property_records as r')->selectRaw('1')->whereColumn('r.id', 'a.record_id')->whereNull('r.deleted_at'))
                    ->select('a.id as subject_id', 'a.record_id', 'a.fiscal_year', 'a.created_at'),
            ),
        ];
    }
}
