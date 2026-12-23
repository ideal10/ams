<?php

namespace App\Office\Enums\Mipg\DocumentManagement;

use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use Illuminate\Database\Eloquent\Builder;

/**
 * The transfers of the Acuerdo AGN 001 de 2024, arts. 4.4.2 to 4.4.5.
 */
enum TransferKind: string
{
    /** From an office to the central archive. */
    case Primary = 'primary';
    /** What is kept for good, to the historical archive. */
    case Secondary = 'secondary';

    public function label(): string
    {
        return match ($this) {
            self::Primary => 'Primaria, al archivo central',
            self::Secondary => 'Secundaria, al archivo histórico',
        };
    }

    /** The stage its files enter. */
    public function stage(): ArchiveStage
    {
        return $this === self::Primary ? ArchiveStage::Central : ArchiveStage::Historical;
    }

    /**
     * Leaves in a query of files the ones it may take: those whose years are
     * over and are in no other process.
     *
     * @param  Builder<ArchiveFile>  $query
     * @param  string  $today  Y-m-d
     * @return Builder<ArchiveFile>
     */
    public function apply(Builder $query, string $today): Builder
    {
        $query = $this === self::Primary
            ? RetentionAlert::Transfer->apply($query, $today)
            : RetentionAlert::Dispose->apply($query, $today)->where('disposition', '!=', FinalDisposition::Elimination);

        return $query->idle();
    }

    /**
     * @return array<string, string> value => label
     */
    public static function labels(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
