<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Services\Mipg\DocumentManagement\ColombianHolidays;
use Carbon\CarbonImmutable;

/**
 * What a new plan starts from, taken from the examples of the Guía de
 * auditoría interna basada en riesgos (Función Pública, v5). Everything can
 * be changed in the plan.
 */
final class PlanDefaults
{
    /** @var list<array{key: string, name: string, weight: int}> */
    public const array CRITERIA = [
        ['key' => 'c1', 'name' => 'Riesgo inherente', 'weight' => 25],
        ['key' => 'c2', 'name' => 'Riesgos de integridad y fiscales', 'weight' => 20],
        ['key' => 'c3', 'name' => 'Tiempo desde la última auditoría', 'weight' => 15],
        ['key' => 'c4', 'name' => 'Hallazgos recurrentes y de entes de control', 'weight' => 15],
        ['key' => 'c5', 'name' => 'Impacto en el presupuesto', 'weight' => 15],
        ['key' => 'c6', 'name' => 'Interés de la alta dirección', 'weight' => 10],
    ];

    /** Days a year each auditor does not have for audits: reason => [label, days]. */
    public const array DEDUCTIONS = [
        'vacations' => ['Vacaciones', 20],
        'leave' => ['Licencias', 2],
        'sick_leave' => ['Incapacidades', 1],
        'permits' => ['Permisos', 2],
        'training' => ['Capacitaciones', 7],
        'legal_reports' => ['Informes de ley', 20],
        'administration' => ['Labores administrativas', 10],
        'requests' => ['Peticiones extraordinarias', 5],
        'external_bodies' => ['Entes externos', 2],
        'advice' => ['Asesorías', 10],
        'other' => ['Otras', 5],
    ];

    public const string OBJECTIVE = 'Evaluar de forma independiente y objetiva el Sistema de Control Interno de la entidad, con auditorías basadas en riesgos que ayuden a cumplir sus objetivos.';

    public const string SCOPE = 'Las auditorías, los seguimientos, los informes de ley y las asesorías de la vigencia.';

    public static function businessDays(int $year): int
    {
        $days = 0;

        for ($day = CarbonImmutable::create($year, 1, 1); $day->year === $year; $day = $day->addDay()) {
            $days += ColombianHolidays::isBusinessDay($day) ? 1 : 0;
        }

        return $days;
    }
}
