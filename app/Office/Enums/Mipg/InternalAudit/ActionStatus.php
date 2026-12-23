<?php

namespace App\Office\Enums\Mipg\InternalAudit;

/**
 * The states of the technical annex of Función Pública. That an open action is
 * overdue is read from its date.
 */
enum ActionStatus: string
{
    case Open = 'open';
    case Reported = 'reported';
    case Effective = 'effective';
    case EffectiveLate = 'effective_late';
    case Ineffective = 'ineffective';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Abierta',
            self::Reported => 'Cumplida, por verificar',
            self::Effective => 'Cumplimiento efectivo',
            self::EffectiveLate => 'Efectivo extemporáneo',
            self::Ineffective => 'Inefectiva',
        };
    }

    /** Whether internal control already verified it. */
    public function isVerified(): bool
    {
        return in_array($this, [self::Effective, self::EffectiveLate, self::Ineffective], true);
    }

    /**
     * @return array<string, string> value => label
     */
    public static function labels(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
