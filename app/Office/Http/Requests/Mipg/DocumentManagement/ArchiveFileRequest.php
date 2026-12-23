<?php

namespace App\Office\Http\Requests\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\AccessLevel;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveSupport;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use App\Office\Services\Mipg\DocumentManagement\ArchiveFileWriter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The data of a file as its form sends them.
 *
 * @phpstan-import-type FileForm from ArchiveFileWriter
 */
class ArchiveFileRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'series_id' => ['required', 'string'],
            'subject' => ['required', 'string', 'max:300'],
            'party_identification' => ['nullable', 'string', 'max:50'],
            'support' => ['required', Rule::enum(ArchiveSupport::class)],
            'access_level' => ['required', Rule::enum(AccessLevel::class)],
            'access_reason' => ['nullable', 'required_unless:access_level,public', 'string', 'max:300'],
            'location_id' => ['nullable', 'string'],
            'folder' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'opened_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.ArchiveClock::today()],
            'revision' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'access_reason.required_unless' => 'Escriba la norma o el motivo por el que la información no es pública.',
            'opened_on.before_or_equal' => 'La fecha de apertura no puede ser futura.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'series_id' => 'serie', 'subject' => 'asunto', 'party_identification' => 'tercero', 'support' => 'soporte', 'access_level' => 'acceso a la información',
            'access_reason' => 'norma o motivo', 'location_id' => 'ubicación', 'folder' => 'carpeta', 'notes' => 'observaciones', 'opened_on' => 'fecha de apertura',
        ];
    }

    /**
     * What does not apply is dropped: the reason of a public file, and the
     * place of one without paper.
     *
     * @return FileForm
     */
    public function form(): array
    {
        $data = $this->validated();
        $hasPaper = $data['support'] !== ArchiveSupport::Electronic->value;

        return [
            'series_id' => $data['series_id'],
            'subject' => $data['subject'],
            'party_identification' => $data['party_identification'] ?? '',
            'support' => $data['support'],
            'access_level' => $data['access_level'],
            'access_reason' => $data['access_level'] === AccessLevel::Public->value ? '' : $data['access_reason'],
            'location_id' => $hasPaper ? ($data['location_id'] ?? null) : null,
            'folder' => $hasPaper ? ($data['folder'] ?? '') : '',
            'notes' => $data['notes'] ?? '',
            'opened_on' => $data['opened_on'] ?? ArchiveClock::today(),
        ];
    }
}
