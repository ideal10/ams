<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\ReportFrequency;
use Carbon\CarbonImmutable;

/**
 * The reports the catalog begins with and the days they are due.
 */
final class LegalReportCalendar
{
    /** MM-DD, or MM-V3 for the third Friday of the month. */
    public const string DAY = '/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01]|V[1-4])$/';

    private const string SUGGESTED = 'Fecha sugerida: confírmela con la norma o con quien lo recibe.';

    /**
     * What Función Pública lists (Concepto 148901 de 2026) and article
     * 2.2.21.4.9 of the Decreto 1083 de 2015. Each entity corrects it.
     *
     * @return list<array{name: string, legal_basis: string, addressee: string, frequency: ReportFrequency, due_days: list<string>, is_published: bool, notes: string, is_active: bool}>
     */
    public static function defaults(): array
    {
        $rows = [
            ['Medición del Modelo Estándar de Control Interno (FURAG)', 'Decreto 1083 de 2015, art. 2.2.23.3', 'Función Pública', ReportFrequency::Annual, [''], false, 'La fecha la fija cada año Función Pública.'],
            ['Evaluación del control interno contable', 'Decreto 1083 de 2015, art. 2.2.21.4.9, lit. d', 'Contaduría General de la Nación, por el CHIP', ReportFrequency::Annual, ['02-28'], false, ''],
            ['Evaluación de la gestión por dependencias', 'Ley 909 de 2004, art. 39', 'Representante legal', ReportFrequency::Annual, ['01-30'], false, ''],
            ['Derechos de autor sobre software', 'Decreto 1083 de 2015, art. 2.2.21.4.9, lit. f; Directiva Presidencial 02 de 2002', 'Dirección Nacional de Derecho de Autor', ReportFrequency::Annual, ['03-V3'], false, 'Hasta el tercer viernes de marzo.'],
            ['Rendición de la cuenta', 'Resolución de la contraloría respectiva', 'Contraloría', ReportFrequency::Annual, [''], false, 'La fecha la fija la contraloría.'],
            ['Evaluación independiente del sistema de control interno', 'Ley 87 de 1993, art. 14', 'Página web de la entidad', ReportFrequency::Semiannual, ['01-31', '07-31'], true, self::SUGGESTED],
            ['Atención de peticiones, quejas, sugerencias y reclamos', 'Ley 1474 de 2011, art. 76', 'Representante legal', ReportFrequency::Semiannual, ['01-31', '07-31'], true, self::SUGGESTED],
            ['Información litigiosa (eKOGUI)', 'Decreto 1069 de 2015, art. 2.2.3.4.1.14', 'Agencia Nacional de Defensa Jurídica del Estado', ReportFrequency::Semiannual, ['01-31', '07-31'], false, 'Obligatorio en el orden nacional. '.self::SUGGESTED, false],
            ['Austeridad en el gasto', 'Decreto 1068 de 2015, art. 2.8.4.8.2', 'Representante legal', ReportFrequency::Quarterly, ['01-31', '04-30', '07-31', '10-31'], true, self::SUGGESTED],
            ['Plan de mejoramiento archivístico', 'Decreto 106 de 2015', 'Archivo General de la Nación', ReportFrequency::Quarterly, ['01-31', '04-30', '07-31', '10-31'], false, 'Si hubo visita del Archivo General de la Nación. '.self::SUGGESTED, false],
            ['Plan de mejoramiento de la contraloría', 'Decreto 1083 de 2015, art. 2.2.21.4.9, lit. i', 'Contraloría', ReportFrequency::Occasional, [], false, 'En las fechas que fije la contraloría.'],
            ['Actos de corrupción', 'Directiva Presidencial 01 de 2015', 'Secretaría de Transparencia', ReportFrequency::Occasional, [], false, ''],
            ['Alertas del control fiscal interno (SACI)', 'Decreto 403 de 2020', 'Contraloría General de la República', ReportFrequency::Occasional, [], false, ''],
            ['Meritocracia: SIGEP y oferta pública de empleos', 'Decreto 1083 de 2015', 'Función Pública y Comisión Nacional del Servicio Civil', ReportFrequency::Occasional, [], false, ''],
            ['Saneamiento contable', 'Normas de la Contaduría General de la Nación', 'Representante legal', ReportFrequency::Occasional, [], false, ''],
        ];

        return array_map(fn (array $row): array => ['name' => $row[0], 'legal_basis' => $row[1], 'addressee' => $row[2], 'frequency' => $row[3], 'due_days' => $row[4], 'is_published' => $row[5], 'notes' => $row[6], 'is_active' => $row[7] ?? true], $rows);
    }

    /** The day of a year, Y-m-d; null when it is not known. */
    public static function day(int $year, string $day): ?string
    {
        if (preg_match(self::DAY, $day) !== 1) {
            return null;
        }

        [$month, $which] = explode('-', $day);
        $first = CarbonImmutable::createStrict($year, (int) $month, 1);

        // A day the month does not have is its last one.
        return ($which[0] === 'V' ? $first->nthOfMonth((int) $which[1], CarbonImmutable::FRIDAY) : $first->setDay(min((int) $which, $first->daysInMonth)))->toDateString();
    }
}
