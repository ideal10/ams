<?php

namespace App\Office\Enums\Mipg\DocumentManagement;

use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a closed file waits for once the years of its stage are over. A series
 * without years in the central archive goes from its office to its final
 * disposition.
 */
enum RetentionAlert: string
{
    /** From the archive of its office to the central one. */
    case Transfer = 'transfer';
    /** Its final disposition. */
    case Dispose = 'dispose';

    public function label(): string
    {
        return match ($this) {
            self::Transfer => 'Por transferir al archivo central',
            self::Dispose => 'Por disposición final',
        };
    }

    /**
     * @return array<string, string> value => label
     */
    public static function labels(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }

    /**
     * Leaves in a query of files the ones that wait for it.
     *
     * @param  Builder<ArchiveFile>  $query
     * @param  string  $today  Y-m-d
     * @return Builder<ArchiveFile>
     */
    public function apply(Builder $query, string $today): Builder
    {
        $query->where('status', ArchiveFileStatus::Closed);

        if ($this === self::Transfer) {
            return $query->where('stage', ArchiveStage::Management)->where('central_years', '>', 0)->where('management_until', '<=', $today);
        }

        return $query->where('central_until', '<=', $today)->where(fn (Builder $ready): Builder => $ready
            ->where('stage', ArchiveStage::Central)
            ->orWhere(fn (Builder $direct): Builder => $direct->where('stage', ArchiveStage::Management)->where('central_years', 0)));
    }
}
