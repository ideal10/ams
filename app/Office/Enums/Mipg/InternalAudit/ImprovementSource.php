<?php

namespace App\Office\Enums\Mipg\InternalAudit;

enum ImprovementSource: string
{
    case InternalAudit = 'internal_audit';
    case Comptroller = 'comptroller';
    case Archive = 'archive';
    case Oversight = 'oversight';
    case SelfAssessment = 'self_assessment';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::InternalAudit => 'Auditoría interna',
            self::Comptroller => 'Contraloría',
            self::Archive => 'Archivo General de la Nación',
            self::Oversight => 'Otro ente de control',
            self::SelfAssessment => 'Autoevaluación o seguimiento',
            self::Other => 'Otra',
        };
    }

    /**
     * @return array<string, string> value => label
     */
    public static function labels(): array
    {
        return array_column(array_map(fn (self $case): array => [$case->value, $case->label()], self::cases()), 1, 0);
    }
}
