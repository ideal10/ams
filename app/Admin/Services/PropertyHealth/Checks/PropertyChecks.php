<?php

namespace App\Admin\Services\PropertyHealth\Checks;

use App\Admin\Services\PropertyHealth\PropertyCheck;
use App\Admin\Services\PropertyHealth\Severity;
use App\Admin\Services\PropertyHealth\SqlCheck;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Checks on the `properties` table itself.
 */
class PropertyChecks
{
    /**
     * @return list<PropertyCheck>
     */
    public static function all(): array
    {
        return [
            new SqlCheck(
                'properties.soft-deleted', 'properties', Severity::Blocking, 'Soft-deleted properties',
                [
                    'what' => 'Properties that carry a deleted_at date. The column exists, but properties are not meant to be deleted.',
                    'why' => 'A deleted property keeps its cadastral code reserved (the code is unique even among deleted rows), is hidden from every list, and cannot receive an IGAC import without being silently restored.',
                    'today' => 'The staff pages and the Financiero bridge ignore it. An IGAC inscription for the same cadastral code restores it, and a cancellation line against it is an error.',
                    'safe_to_ignore' => 'Only if it was removed on purpose and nothing references it. If it still has live records, owners or documents it is almost certainly a mistake.',
                ],
                ['cadastral_code' => 'Cadastral code', 'deleted_at' => 'Deleted at', 'live_records' => 'Live records', 'live_owners' => 'Live owners'],
                'properties',
                fn () => DB::table('properties as p')
                    ->whereNotNull('p.deleted_at')
                    ->select('p.id as subject_id', 'p.cadastral_code', 'p.deleted_at')
                    ->selectSub(self::liveCount('property_records'), 'live_records')
                    ->selectSub(self::liveCount('property_owners'), 'live_owners'),
            ),

            new SqlCheck(
                'properties.duplicate-code', 'properties', Severity::Blocking, 'Duplicate properties (same cadastral code)',
                [
                    'what' => 'Properties whose cadastral code is the same once spaces, non-breaking spaces and letter case are ignored.',
                    'why' => 'The same land is split over two rows, so its owners, records, invoices and assessments are divided between them and searches find only part of its history.',
                    'today' => 'The database only rejects byte-identical codes, so these coexist. Imports match the exact code, so each variant keeps receiving its own data.',
                    'safe_to_ignore' => 'No. Merge them (a later step of this tool), unless the two rows really are different properties.',
                ],
                ['cadastral_code' => 'Cadastral code', 'normalized' => 'Normalized', 'deleted_at' => 'Deleted at'],
                'properties',
                fn () => DB::table('properties as p')
                    ->whereRaw(self::normalizedCode('p').' IN (SELECT n FROM (SELECT '.self::normalizedCode('q').' AS n FROM properties q GROUP BY n HAVING COUNT(*) > 1) duplicates)')
                    ->select('p.id as subject_id', 'p.cadastral_code', 'p.deleted_at')
                    ->selectRaw(self::normalizedCode('p').' as normalized'),
            ),

            new SqlCheck(
                'properties.duplicate-registration', 'properties', Severity::Info, 'Same registration number on different properties',
                [
                    'what' => 'Live properties that share a registration number (matrícula inmobiliaria) but have different cadastral codes.',
                    'why' => 'It can mean a duplicated property, a re-numbered cadastral code, or a registration number copied by mistake.',
                    'today' => 'Nothing depends on the registration number being unique.',
                    'safe_to_ignore' => 'Often yes: a registration number can legitimately cover several parcels. Review before merging anything.',
                ],
                ['cadastral_code' => 'Cadastral code', 'registration_number' => 'Registration number'],
                'properties',
                fn () => DB::table('properties as p')
                    ->whereNull('p.deleted_at')
                    ->where('p.registration_number', '<>', '')
                    ->whereIn('p.registration_number', fn (Builder $shared) => $shared->from('properties')
                        ->select('registration_number')
                        ->whereNull('deleted_at')
                        ->where('registration_number', '<>', '')
                        ->groupBy('registration_number')
                        ->havingRaw('COUNT(DISTINCT cadastral_code) > 1'))
                    ->select('p.id as subject_id', 'p.cadastral_code', 'p.registration_number'),
            ),

            new SqlCheck(
                'properties.cadastral-format', 'properties', Severity::Warning, 'Cadastral codes that are not 25 digits',
                [
                    'what' => 'Live properties whose cadastral code is not exactly 25 digits (extra characters, spaces, letters, or another length).',
                    'why' => 'Inscription lines and IGAC files use 25 characters; a different shape usually means a typing error or a legacy code that will not match imports.',
                    'today' => 'Mutations require 25 characters for new inscriptions, but cancellations accept any length because legacy rows vary.',
                    'safe_to_ignore' => 'If the code is a genuine legacy format used consistently by this municipality.',
                ],
                ['cadastral_code' => 'Cadastral code', 'length' => 'Length'],
                'properties',
                fn () => DB::table('properties as p')
                    ->whereNull('p.deleted_at')
                    ->whereRaw("p.cadastral_code NOT REGEXP '^[0-9]{25}$'")
                    ->select('p.id as subject_id', 'p.cadastral_code')
                    ->selectRaw('CHAR_LENGTH(p.cadastral_code) as length'),
            ),

            new SqlCheck(
                'properties.no-records', 'properties', Severity::Warning, 'Properties without any record',
                [
                    'what' => 'Live properties that have no live property record (no appraisal, address or area for any year).',
                    'why' => 'Nothing can be assessed or billed for it, and it is hidden from address searches.',
                    'today' => 'Staff can open it, but tax calculation returns nothing for it.',
                    'safe_to_ignore' => 'If it was created by an import that failed halfway, or is waiting for its first record.',
                ],
                ['cadastral_code' => 'Cadastral code', 'live_records' => 'Live records', 'live_owners' => 'Live owners'],
                'properties',
                fn () => DB::table('properties as p')
                    ->whereNull('p.deleted_at')
                    ->whereNotExists(fn (Builder $records) => $records->from('property_records as r')->selectRaw('1')->whereColumn('r.property_id', 'p.id')->whereNull('r.deleted_at'))
                    ->select('p.id as subject_id', 'p.cadastral_code')
                    ->selectSub(self::liveCount('property_records'), 'live_records')
                    ->selectSub(self::liveCount('property_owners'), 'live_owners'),
            ),

            new SqlCheck(
                'properties.no-owners', 'properties', Severity::Warning, 'Properties without any owner',
                [
                    'what' => 'Live properties that have no live owner.',
                    'why' => 'Invoices and certificates have nobody to name, and the property is hidden from owner searches.',
                    'today' => 'The pages list the property but show no owner; documents that need a payer fail or print blank.',
                    'safe_to_ignore' => 'If the owner is genuinely unknown and nobody needs to bill the property yet.',
                ],
                ['cadastral_code' => 'Cadastral code', 'live_records' => 'Live records', 'live_owners' => 'Live owners'],
                'properties',
                fn () => DB::table('properties as p')
                    ->whereNull('p.deleted_at')
                    ->whereNotExists(fn (Builder $owners) => $owners->from('property_owners as o')->selectRaw('1')->whereColumn('o.property_id', 'p.id')->whereNull('o.deleted_at'))
                    ->select('p.id as subject_id', 'p.cadastral_code')
                    ->selectSub(self::liveCount('property_records'), 'live_records')
                    ->selectSub(self::liveCount('property_owners'), 'live_owners'),
            ),

            new SqlCheck(
                'properties.registration-format', 'properties', Severity::Info, 'Blank or padded registration numbers',
                [
                    'what' => 'Registration numbers that are an empty string or have leading or trailing spaces.',
                    'why' => 'An empty string is not the same as "no registration number", and padded values never match a search for the clean number.',
                    'today' => 'Searches use LIKE, so padded values are still found by a partial search.',
                    'safe_to_ignore' => 'Yes, it is cosmetic. Cleaning it is optional.',
                ],
                ['cadastral_code' => 'Cadastral code', 'registration_number' => 'Registration number'],
                'properties',
                fn () => DB::table('properties as p')
                    ->whereNotNull('p.registration_number')
                    ->where(fn (Builder $q) => $q->where('p.registration_number', '')->orWhereRaw('CHAR_LENGTH(p.registration_number) <> CHAR_LENGTH(TRIM(p.registration_number))'))
                    ->select('p.id as subject_id', 'p.cadastral_code')
                    ->selectRaw("CONCAT('[', p.registration_number, ']') as registration_number"),
            ),
        ];
    }

    /**
     * Case-, space- and NBSP-insensitive form of a cadastral code, for finding
     * variants the unique index cannot see.
     */
    public static function normalizedCode(string $alias): string
    {
        return "UPPER(REPLACE(REPLACE(REPLACE(TRIM({$alias}.cadastral_code), ' ', ''), CONVERT(UNHEX('C2A0') USING utf8mb4), ''), CHAR(9), ''))";
    }

    private static function liveCount(string $table): Builder
    {
        return DB::table($table.' as child')
            ->selectRaw('COUNT(*)')
            ->whereColumn('child.property_id', 'p.id')
            ->whereNull('child.deleted_at');
    }
}
