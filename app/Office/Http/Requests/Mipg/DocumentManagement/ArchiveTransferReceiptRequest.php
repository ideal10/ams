<?php

namespace App\Office\Http\Requests\Mipg\DocumentManagement;

use Illuminate\Foundation\Http\FormRequest;

/**
 * What the keeper of the archive answers about each file of a transfer.
 */
class ArchiveTransferReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:500'],
            'answers' => ['required', 'array'],
            'answers.*.file' => ['required', 'string', 'max:12'],
            'answers.*.is_accepted' => ['required', 'boolean'],
            'answers.*.reason' => ['nullable', 'string', 'max:300'],
            'answers.*.location_id' => ['nullable', 'string', 'max:26'],
            'answers.*.folder' => ['nullable', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['note' => 'nota', 'answers' => 'expedientes', 'answers.*.file' => 'expediente', 'answers.*.is_accepted' => 'respuesta', 'answers.*.reason' => 'motivo', 'answers.*.location_id' => 'ubicación', 'answers.*.folder' => 'carpeta'];
    }

    /**
     * @return array<string, array{is_accepted: bool, reason: string, location_id: string|null, folder: string}> by the number of the file
     */
    public function answers(): array
    {
        $answers = [];

        foreach ($this->validated('answers') as $row) {
            $answers[$row['file']] = [
                'is_accepted' => filter_var($row['is_accepted'], FILTER_VALIDATE_BOOL), 'reason' => trim($row['reason'] ?? ''), 'location_id' => $row['location_id'] ?? null, 'folder' => trim($row['folder'] ?? ''),
            ];
        }

        return $answers;
    }
}
