<?php

namespace App\Admin\Services\PropertyHealth\Repairs;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Helpers shared by the repairs: reading the subject a finding names and
 * rejecting bad input with a message the reviewer sees.
 */
class Subject
{
    /**
     * Property id and fiscal year from a `property:year[:more]` subject id.
     *
     * @return array{0: string, 1: int}
     */
    public static function propertyYear(string $subjectId): array
    {
        $parts = explode(':', $subjectId);

        if (count($parts) < 2 || $parts[0] === '' || ! ctype_digit($parts[1])) {
            throw self::invalid('subject_id', 'This finding does not name a property and a fiscal year.');
        }

        return [$parts[0], (int) $parts[1]];
    }

    /**
     * Live owners of a property year, first owner first.
     *
     * @return list<array<string, mixed>>
     */
    public static function liveOwners(string $propertyId, int $year): array
    {
        return DB::table('property_owners')
            ->where('property_id', $propertyId)
            ->where('fiscal_year', $year)
            ->whereNull('deleted_at')
            ->orderBy('order')->orderBy('created_at')->orderBy('id')
            ->get()
            ->map(fn (object $row) => (array) $row)
            ->all();
    }

    public static function invalid(string $field, string $message): ValidationException
    {
        return ValidationException::withMessages([$field => $message]);
    }
}
