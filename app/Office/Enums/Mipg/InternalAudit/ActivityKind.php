<?php

namespace App\Office\Enums\Mipg\InternalAudit;

/**
 * What the annual plan is made of, by the roles of internal control.
 */
enum ActivityKind: string
{
    case Audit = 'audit';
    case FollowUp = 'follow_up';
    case LegalReport = 'legal_report';
    case Advice = 'advice';
    case ExternalBody = 'external_body';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Audit => 'Auditoría',
            self::FollowUp => 'Seguimiento',
            self::LegalReport => 'Informe de ley',
            self::Advice => 'Asesoría y prevención',
            self::ExternalBody => 'Relación con entes de control',
            self::Other => 'Otra',
        };
    }

    /** The days of the others are already taken from what an auditor has. */
    public function takesAuditDays(): bool
    {
        return in_array($this, [self::Audit, self::FollowUp], true);
    }

    /**
     * @return array<string, string> value => label
     */
    public static function labels(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
