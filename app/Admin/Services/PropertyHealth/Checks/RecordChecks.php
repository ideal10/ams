<?php

namespace App\Admin\Services\PropertyHealth\Checks;

use App\Admin\Services\PropertyHealth\PropertyCheck;
use App\Admin\Services\PropertyHealth\Severity;
use App\Admin\Services\PropertyHealth\SqlCheck;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Checks on `property_records` (the per-year appraisal and description).
 */
class RecordChecks
{
    /** Earliest fiscal year that is plausible for a property tax record. */
    public const MIN_YEAR = 1990;

    /**
     * @return list<PropertyCheck>
     */
    public static function all(): array
    {
        return [
            new SqlCheck(
                'records.multiple-versions', 'records', Severity::Warning, 'Several live records for the same fiscal year',
                [
                    'what' => 'Properties with more than one live record in the same fiscal year.',
                    'why' => 'Each page and document has to pick one of them. They agree on the newest one, but the older versions still count in some totals and clutter the history.',
                    'today' => 'Code treats this as normal ("IGAC re-issues, imported history") and always uses the newest version, recording a warning on mutations.',
                    'safe_to_ignore' => 'Yes, when the older versions are genuine history. Remove an older version only after checking nothing was assessed against it.',
                ],
                ['cadastral_code' => 'Cadastral code', 'fiscal_year' => 'Fiscal year', 'versions' => 'Versions', 'newest' => 'Newest created'],
                'property_year',
                fn () => DB::table('property_records as r')
                    ->join('properties as p', 'p.id', '=', 'r.property_id')
                    ->whereNull('r.deleted_at')
                    ->groupBy('r.property_id', 'r.fiscal_year', 'p.cadastral_code')
                    ->havingRaw('COUNT(*) > 1')
                    ->selectRaw("CONCAT(r.property_id, ':', r.fiscal_year) as subject_id")
                    ->selectRaw('p.cadastral_code, r.fiscal_year, COUNT(*) as versions, MAX(r.created_at) as newest'),
            ),

            new SqlCheck(
                'records.placeholder', 'records', Severity::Info, 'Placeholder records from the legacy migration',
                [
                    'what' => 'Live records with an empty address and zero hectares, square metres and built area.',
                    'why' => 'The DFU migration created these when a year had no description to copy. They are not real measurements.',
                    'today' => 'They behave like any record, so a zero area can be billed as if it were true.',
                    'safe_to_ignore' => 'Yes, unless the year is billed. Nothing here is corrected automatically.',
                ],
                ['cadastral_code' => 'Cadastral code', 'fiscal_year' => 'Fiscal year', 'created_at' => 'Created'],
                'property_records',
                fn () => DB::table('property_records as r')
                    ->join('properties as p', 'p.id', '=', 'r.property_id')
                    ->whereNull('r.deleted_at')
                    ->whereRaw("TRIM(r.address) = ''")
                    ->where('r.hectares', 0)->where('r.square_meters', 0)->where('r.built_area', 0)
                    ->select('r.id as subject_id', 'p.cadastral_code', 'r.fiscal_year', 'r.created_at'),
            ),

            new SqlCheck(
                'records.bad-property-type', 'records', Severity::Warning, 'Records with a missing or unknown property type',
                [
                    'what' => 'Live records whose property type is empty or points to a type that does not exist.',
                    'why' => 'The type decides the rate and the rural/urban rules, and the column has no foreign key to protect it.',
                    'today' => 'The tax calculation and the property pages show a blank type, and rate lookups may fall back to defaults.',
                    'safe_to_ignore' => 'No, if the year is ever billed. The type can usually be derived from the cadastral code prefix.',
                ],
                ['cadastral_code' => 'Cadastral code', 'fiscal_year' => 'Fiscal year', 'property_type_id' => 'Property type id'],
                'property_records',
                fn () => DB::table('property_records as r')
                    ->join('properties as p', 'p.id', '=', 'r.property_id')
                    ->whereNull('r.deleted_at')
                    ->where(fn (Builder $q) => $q->whereNull('r.property_type_id')
                        ->orWhereNotExists(fn (Builder $types) => $types->from('property_types as t')->selectRaw('1')->whereColumn('t.id', 'r.property_type_id')))
                    ->select('r.id as subject_id', 'p.cadastral_code', 'r.fiscal_year', 'r.property_type_id'),
            ),

            new SqlCheck(
                'records.bad-fiscal-year', 'records', Severity::Warning, 'Records with an implausible fiscal year',
                [
                    'what' => 'Live records whose fiscal year is 0, before '.self::MIN_YEAR.' or after next year.',
                    'why' => 'A MySQL YEAR column turns an out-of-range value into 0000, and a wrong year hides the record from every year-based screen.',
                    'today' => 'The record exists but never appears in the year it should belong to.',
                    'safe_to_ignore' => 'No. A genuinely old record before '.self::MIN_YEAR.' is the only exception.',
                ],
                ['cadastral_code' => 'Cadastral code', 'fiscal_year' => 'Fiscal year', 'created_at' => 'Created'],
                'property_records',
                fn () => DB::table('property_records as r')
                    ->join('properties as p', 'p.id', '=', 'r.property_id')
                    ->whereNull('r.deleted_at')
                    ->where(fn (Builder $q) => $q->where('r.fiscal_year', '<', self::MIN_YEAR)->orWhere('r.fiscal_year', '>', now()->year + 1))
                    ->select('r.id as subject_id', 'p.cadastral_code', 'r.fiscal_year', 'r.created_at'),
            ),

            new SqlCheck(
                'records.paid-and-settled', 'records', Severity::Info, 'Records marked both paid and settled',
                [
                    'what' => 'Live records that have both a paid date and a settled (forgiven or exempted) date.',
                    'why' => 'A year is normally closed one way or the other, so the two together hint that one of them was set by mistake.',
                    'today' => 'Both dates remove the year from the outstanding debt, so the debt is correct either way.',
                    'safe_to_ignore' => 'Yes, in most cases: an exemption granted after payment legitimately produces this.',
                ],
                ['cadastral_code' => 'Cadastral code', 'fiscal_year' => 'Fiscal year', 'paid_at' => 'Paid at', 'settled_at' => 'Settled at'],
                'property_records',
                fn () => DB::table('property_records as r')
                    ->join('properties as p', 'p.id', '=', 'r.property_id')
                    ->whereNull('r.deleted_at')->whereNotNull('r.paid_at')->whereNotNull('r.settled_at')
                    ->select('r.id as subject_id', 'p.cadastral_code', 'r.fiscal_year', 'r.paid_at', 'r.settled_at'),
            ),
        ];
    }
}
