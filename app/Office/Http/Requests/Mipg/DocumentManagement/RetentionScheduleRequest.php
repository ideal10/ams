<?php

namespace App\Office\Http\Requests\Mipg\DocumentManagement;

use App\Office\Exceptions\Mipg\DocumentManagement\DocumentManagementException;
use App\Office\Models\Mipg\DocumentManagement\RetentionSchedule;
use App\Office\Services\Mipg\DocumentManagement\RetentionSeriesRow;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A version of the retention table as its form sends it. The series come as
 * one JSON text: a long table would pass PHP's limit of input fields.
 */
class RetentionScheduleRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'approval_act' => ['nullable', 'string', 'max:200'],
            'approval_date' => ['nullable', 'date_format:Y-m-d'],
            'validation_act' => ['nullable', 'string', 'max:200'],
            'validation_date' => ['nullable', 'date_format:Y-m-d'],
            'registry_number' => ['nullable', 'string', 'max:100'],
            'registry_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'series' => ['present', 'nullable', 'json'],
            'revision' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nombre de la versión', 'approval_act' => 'acto de aprobación', 'approval_date' => 'fecha del acto', 'validation_act' => 'acta de convalidación',
            'validation_date' => 'fecha de convalidación', 'registry_number' => 'registro en el RUSD', 'registry_date' => 'fecha del registro', 'notes' => 'observaciones', 'series' => 'series',
        ];
    }

    /**
     * @return array<string, string|null>
     */
    public function details(): array
    {
        return [...array_fill_keys(RetentionSchedule::HEADER, null), ...$this->safe()->only(RetentionSchedule::HEADER)];
    }

    /**
     * @return list<RetentionSeriesRow>
     *
     * @throws DocumentManagementException
     */
    public function series(): array
    {
        $rows = json_decode((string) $this->validated('series'), true);

        return RetentionSeriesRow::list(is_array($rows) ? array_values($rows) : []);
    }
}
