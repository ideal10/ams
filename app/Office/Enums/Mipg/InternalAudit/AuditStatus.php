<?php

namespace App\Office\Enums\Mipg\InternalAudit;

enum AuditStatus: string
{
    case Planning = 'planning';
    case Execution = 'execution';
    case Communication = 'communication';
    case Issued = 'issued';
    case Closed = 'closed';
    case Annulled = 'annulled';

    public function label(): string
    {
        return match ($this) {
            self::Planning => 'En planeación',
            self::Execution => 'En ejecución',
            self::Communication => 'En comunicación',
            self::Issued => 'Informe emitido',
            self::Closed => 'Cerrada',
            self::Annulled => 'Anulada',
        };
    }

    /** Whether its team still works on it. */
    public function isActive(): bool
    {
        return in_array($this, [self::Planning, self::Execution, self::Communication], true);
    }

    /**
     * @return array<string, string> value => label
     */
    public static function labels(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
