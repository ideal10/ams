<?php

namespace App\Admin\Services\PropertyHealth\Checks;

use App\Admin\Services\PropertyHealth\PropertyCheck;
use App\Admin\Services\PropertyHealth\Severity;
use App\Admin\Services\PropertyHealth\SqlCheck;
use App\Enums\IdType;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Checks on `property_owners`. Only live (not deleted) owners are examined.
 */
class OwnerChecks
{
    /**
     * @return list<PropertyCheck>
     */
    public static function all(): array
    {
        $perYear = ['cadastral_code' => 'Cadastral code', 'fiscal_year' => 'Fiscal year', 'owners' => 'Owners'];

        return [
            new SqlCheck(
                'owners.invalid-type', 'owners', Severity::Blocking, 'Owners with an unknown document type',
                [
                    'what' => 'Live owners whose identification type is not exactly one the application knows (for example CC in capitals, or an empty value). The comparison is case-sensitive because the application\'s is.',
                    'why' => 'The type is read through an enum, so one unknown value makes the property page that lists the owner fail instead of just showing a blank.',
                    'today' => 'The owners tab and every API that lists this property\'s owners raise an error.',
                    'safe_to_ignore' => 'No. Fix it so the property can be opened.',
                ],
                ['cadastral_code' => 'Cadastral code', 'fiscal_year' => 'Fiscal year', 'identification_type' => 'Type', 'identification_number' => 'Number', 'name' => 'Name'],
                'property_owners',
                fn () => self::owners()
                    ->whereRaw(
                        'BINARY o.identification_type NOT IN ('.implode(',', array_fill(0, count(IdType::cases()), '?')).')',
                        array_map(fn (IdType $type) => $type->value, IdType::cases()),
                    )
                    ->select('o.id as subject_id', 'p.cadastral_code', 'o.fiscal_year', 'o.identification_type', 'o.identification_number', 'o.name'),
            ),

            new SqlCheck(
                'owners.multiple-main', 'owners', Severity::Warning, 'Several main owners in the same year',
                [
                    'what' => 'Property years where more than one live owner is flagged as the main owner.',
                    'why' => 'Documents name one payer per year; with several mains, which one is used depends on the lowest owner order.',
                    'today' => 'The lowest-order main owner wins everywhere. Nothing breaks, but the choice is accidental.',
                    'safe_to_ignore' => 'Yes, when the lowest-order main owner is the right payer.',
                ],
                $perYear + ['mains' => 'Main owners'],
                'property_year',
                fn () => self::perYear()->havingRaw('SUM(o.is_main) > 1')->selectRaw('SUM(o.is_main) as mains'),
            ),

            new SqlCheck(
                'owners.no-main', 'owners', Severity::Warning, 'Years with owners but no main owner',
                [
                    'what' => 'Property years that have live owners, none of them flagged as main.',
                    'why' => 'Without a main owner the year has no designated payer.',
                    'today' => 'The code falls back to the closest earlier year that has owners and logs a warning, so a document may name a previous year\'s owner.',
                    'safe_to_ignore' => 'Yes, when the earlier year\'s owner is still the right payer.',
                ],
                $perYear,
                'property_year',
                fn () => self::perYear()->havingRaw('SUM(o.is_main) = 0'),
            ),

            new SqlCheck(
                'owners.duplicate-order', 'owners', Severity::Warning, 'Owners sharing the same order in a year',
                [
                    'what' => 'Property years where two live owners have the same order number.',
                    'why' => 'The order says who comes first. Two with the same number make the order ambiguous.',
                    'today' => 'Owners tie and are listed in an arbitrary order; the lowest order is picked as main when no main is flagged.',
                    'safe_to_ignore' => 'Yes, if nothing depends on which of them is first.',
                ],
                $perYear + ['order' => 'Order'],
                'property_year',
                fn () => DB::table('property_owners as o')
                    ->join('properties as p', 'p.id', '=', 'o.property_id')
                    ->whereNull('o.deleted_at')
                    ->groupBy('o.property_id', 'o.fiscal_year', 'o.order', 'p.cadastral_code')
                    ->havingRaw('COUNT(*) > 1')
                    ->selectRaw("CONCAT(o.property_id, ':', o.fiscal_year, ':', o.`order`) as subject_id")
                    ->selectRaw('p.cadastral_code, o.fiscal_year, COUNT(*) as owners, o.`order` as `order`'),
            ),

            new SqlCheck(
                'owners.duplicate-document', 'owners', Severity::Info, 'The same document listed twice in a year',
                [
                    'what' => 'Property years where one document number appears on more than one live owner.',
                    'why' => 'Usually one person was entered twice. Placeholder numbers such as 0 also show up here.',
                    'today' => 'Document generation drops duplicates by document number, so the person appears once.',
                    'safe_to_ignore' => 'Yes. It is a data-quality hint.',
                ],
                $perYear + ['identification_number' => 'Document'],
                'property_year',
                fn () => DB::table('property_owners as o')
                    ->join('properties as p', 'p.id', '=', 'o.property_id')
                    ->whereNull('o.deleted_at')
                    ->groupBy('o.property_id', 'o.fiscal_year', 'o.identification_number', 'p.cadastral_code')
                    ->havingRaw('COUNT(*) > 1')
                    ->selectRaw("CONCAT(o.property_id, ':', o.fiscal_year, ':', o.identification_number) as subject_id")
                    ->selectRaw('p.cadastral_code, o.fiscal_year, COUNT(*) as owners, o.identification_number'),
            ),

            new SqlCheck(
                'owners.blank-fields', 'owners', Severity::Warning, 'Owners with a blank name or document',
                [
                    'what' => 'Live owners whose name or document number is empty or only spaces.',
                    'why' => 'Documents need to print who the owner is and how to identify them.',
                    'today' => 'The owner shows as an empty line; documents print a blank name or number.',
                    'safe_to_ignore' => 'Only if the owner is genuinely unknown.',
                ],
                ['cadastral_code' => 'Cadastral code', 'fiscal_year' => 'Fiscal year', 'name' => 'Name', 'identification_number' => 'Document'],
                'property_owners',
                fn () => self::owners()
                    ->where(fn (Builder $q) => $q->whereRaw("TRIM(o.name) = ''")->orWhereRaw("TRIM(o.identification_number) = ''"))
                    ->select('o.id as subject_id', 'p.cadastral_code', 'o.fiscal_year', 'o.name', 'o.identification_number'),
            ),

            new SqlCheck(
                'owners.placeholder-document', 'owners', Severity::Info, 'Owners with a placeholder document (only zeros)',
                [
                    'what' => 'Live owners whose document number is made only of zeros, such as 0 or 000.',
                    'why' => 'IGAC and the legacy system use zeros when the real document is unknown. Several unrelated people can share it.',
                    'today' => 'These owners are listed normally. Searching for the document 0 finds all of them, and an Ecollect query by 0 matches all of them.',
                    'safe_to_ignore' => 'Yes. It is legitimate legacy data; it only needs attention when you need to identify the person.',
                ],
                ['cadastral_code' => 'Cadastral code', 'fiscal_year' => 'Fiscal year', 'identification_type' => 'Type', 'identification_number' => 'Document', 'name' => 'Name'],
                'property_owners',
                fn () => self::owners()
                    ->whereRaw("o.identification_number REGEXP '^0+$'")
                    ->select('o.id as subject_id', 'p.cadastral_code', 'o.fiscal_year', 'o.identification_type', 'o.identification_number', 'o.name'),
            ),

            new SqlCheck(
                'owners.total-mismatch', 'owners', Severity::Info, 'Owner totals that are empty or do not match',
                [
                    'what' => 'Property years where the stored owner total is empty or differs from the number of live owners.',
                    'why' => 'The total is advisory. The DFU migration never filled it in.',
                    'today' => 'Pages count the owners live, so nothing shows the stored value.',
                    'safe_to_ignore' => 'Yes.',
                ],
                $perYear + ['min_total' => 'Lowest total', 'max_total' => 'Highest total'],
                'property_year',
                fn () => self::perYear()
                    ->havingRaw('SUM(o.total IS NULL) > 0 OR MIN(o.total) <> COUNT(*) OR MAX(o.total) <> COUNT(*)')
                    ->selectRaw('MIN(o.total) as min_total, MAX(o.total) as max_total'),
            ),

            new SqlCheck(
                'owners.bad-year', 'owners', Severity::Warning, 'Owners with an implausible fiscal year',
                [
                    'what' => 'Live owners whose fiscal year is 0, before '.RecordChecks::MIN_YEAR.' or after next year.',
                    'why' => 'The fiscal year places the owner in the history; the legacy migration derived it from a date, so a bad date gives a bad year.',
                    'today' => 'The owner never appears in the year it belongs to, and can become the "closest earlier" owner by accident.',
                    'safe_to_ignore' => 'No.',
                ],
                ['cadastral_code' => 'Cadastral code', 'fiscal_year' => 'Fiscal year', 'created_at' => 'Created', 'name' => 'Name'],
                'property_owners',
                fn () => self::owners()
                    ->where(fn (Builder $q) => $q->where('o.fiscal_year', '<', RecordChecks::MIN_YEAR)->orWhere('o.fiscal_year', '>', now()->year + 1))
                    ->select('o.id as subject_id', 'p.cadastral_code', 'o.fiscal_year', 'o.created_at', 'o.name'),
            ),

            new SqlCheck(
                'owners.all-deleted', 'owners', Severity::Warning, 'Properties whose owners are all deleted',
                [
                    'what' => 'Live properties that have owner rows, every one of them deleted.',
                    'why' => 'An IGAC cancellation or a mutation removed the owners and nothing replaced them, so the property looks as if it never had one.',
                    'today' => 'The property shows no owner. The owner is still in the database, hidden.',
                    'safe_to_ignore' => 'Yes, if the cancellation was real and a new inscription is still to come.',
                ],
                ['cadastral_code' => 'Cadastral code', 'deleted_owners' => 'Deleted owners'],
                'properties',
                fn () => DB::table('properties as p')
                    ->whereNull('p.deleted_at')
                    ->whereExists(fn (Builder $any) => $any->from('property_owners as d')->selectRaw('1')->whereColumn('d.property_id', 'p.id'))
                    ->whereNotExists(fn (Builder $live) => $live->from('property_owners as l')->selectRaw('1')->whereColumn('l.property_id', 'p.id')->whereNull('l.deleted_at'))
                    ->select('p.id as subject_id', 'p.cadastral_code')
                    ->selectSub(DB::table('property_owners as c')->selectRaw('COUNT(*)')->whereColumn('c.property_id', 'p.id'), 'deleted_owners'),
            ),
        ];
    }

    private static function owners(): Builder
    {
        return DB::table('property_owners as o')
            ->join('properties as p', 'p.id', '=', 'o.property_id')
            ->whereNull('o.deleted_at');
    }

    /**
     * One row per property and fiscal year, with the live owner count.
     */
    private static function perYear(): Builder
    {
        return self::owners()
            ->groupBy('o.property_id', 'o.fiscal_year', 'p.cadastral_code')
            ->selectRaw("CONCAT(o.property_id, ':', o.fiscal_year) as subject_id")
            ->selectRaw('p.cadastral_code, o.fiscal_year, COUNT(*) as owners');
    }
}
