<?php

namespace App\Office\Services\Treasury\PropertyDataImport;

use App\Office\Support\LocalDate;
use Illuminate\Support\Carbon;

/**
 * Parses fixed-width IGAC lines. Offsets ported verbatim from v0.1
 * (ams-main PredialIgacUpdateJob and UpdateIgacController).
 *
 * R1/R2 annual lines are 312 or 297 chars wide; RES lines are 410.
 * Callers are responsible for width validation and CP1252→UTF-8 conversion.
 */
class IgacLineParser
{
    public function parseR1(string $line): IgacR1Data
    {
        $cadastralCode = mb_substr($line, 5, 25);

        return new IgacR1Data(
            cadastral_code: $cadastralCode,
            property_type_code: mb_substr($cadastralCode, 0, 2),
            owner_order: (int) mb_substr($line, 31, 3),
            owner_total: (int) mb_substr($line, 34, 3),
            owner_name: rtrim(mb_substr($line, 37, 100)),
            document_type: mb_substr($line, 138, 1),
            document: rtrim(mb_substr($line, 139, 12)),
            address: rtrim(mb_substr($line, 151, 100)),
            economic_destination_code: mb_substr($line, 252, 1),
            hectares: (float) mb_substr($line, 253, 11),
            square_meters: (float) mb_substr($line, 264, 4),
            built_area: (float) mb_substr($line, 268, 6),
            appraisal_value: (float) mb_substr($line, 274, 15),
            date: Carbon::createFromFormat('dmY', mb_substr($line, 289, 8))->startOfDay(),
        );
    }

    public function parseR2(string $line): IgacR2Data
    {
        return new IgacR2Data(
            cadastral_code: mb_substr($line, 5, 25),
            owner_total: (int) mb_substr($line, 34, 3),
            stratum: (int) mb_substr($line, 171, 1),
        );
    }

    public function parseRes(string $line): IgacResData
    {
        $cadastralCode = mb_substr($line, 36, 25);
        $cancelaInscribe = mb_substr($line, 61, 1);
        $recordType = (int) mb_substr($line, 62, 1);

        $date = Carbon::hasFormat(mb_substr($line, 321, 8), 'dmY')
            ? Carbon::createFromFormat('dmY', mb_substr($line, 321, 8))->startOfDay()
            : Carbon::parse(LocalDate::today());

        $payload = null;

        if ($recordType === 1) {
            $payload = new IgacR1Data(
                cadastral_code: $cadastralCode,
                property_type_code: mb_substr($cadastralCode, 0, 2),
                owner_order: (int) mb_substr($line, 63, 3),
                owner_total: (int) mb_substr($line, 66, 3),
                owner_name: rtrim(mb_substr($line, 69, 100)),
                document_type: mb_substr($line, 170, 1),
                document: rtrim(mb_substr($line, 171, 12)),
                address: rtrim(mb_substr($line, 183, 100)),
                economic_destination_code: mb_substr($line, 284, 1),
                hectares: (float) mb_substr($line, 285, 11),
                square_meters: (float) mb_substr($line, 296, 4),
                built_area: (float) mb_substr($line, 300, 6),
                appraisal_value: (float) mb_substr($line, 306, 15),
                date: $date,
            );
        }

        return new IgacResData(
            resolution_number: rtrim(mb_substr($line, 5, 13)),
            filing_number: rtrim(mb_substr($line, 18, 15)),
            procedure_type: mb_substr($line, 33, 2),
            mutation_class: mb_substr($line, 35, 1),
            cadastral_code: $cadastralCode,
            property_type_code: mb_substr($cadastralCode, 0, 2),
            cancels: $cancelaInscribe === 'C',
            inscribes: $cancelaInscribe === 'I',
            record_type: $recordType,
            owner_order: (int) mb_substr($line, 63, 3),
            owner_total: (int) mb_substr($line, 66, 3),
            date: $date,
            payload: $payload,
        );
    }
}
