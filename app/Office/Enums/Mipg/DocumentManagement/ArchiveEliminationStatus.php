<?php

namespace App\Office\Enums\Mipg\DocumentManagement;

enum ArchiveEliminationStatus: string
{
    case Proposed = 'proposed';
    case Published = 'published';
    case Approved = 'approved';
    case Executed = 'executed';
    case Annulled = 'annulled';

    /** The ones in progress, whose files are in nothing else. */
    public const array ACTIVE = [self::Proposed, self::Published, self::Approved];

    public function label(): string
    {
        return match ($this) {
            self::Proposed => 'Propuesta',
            self::Published => 'Publicada',
            self::Approved => 'Aprobada',
            self::Executed => 'Ejecutada',
            self::Annulled => 'Anulada',
        };
    }

    public function isActive(): bool
    {
        return in_array($this, self::ACTIVE, true);
    }

    /**
     * @return array<string, string> value => label
     */
    public static function labels(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
