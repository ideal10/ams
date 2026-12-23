<?php

namespace App\Office\Http\Requests\Mipg\DocumentManagement;

use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use App\Office\Services\Mipg\DocumentManagement\ArchiveFileWriter;
use App\Office\Services\Mipg\DocumentManagement\ArchiveStorage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * The documents to add to a file. `is_paper` tells one in paper from one
 * whose upload did not arrive.
 *
 * @phpstan-import-type DocumentForm from ArchiveFileWriter
 */
class ArchiveDocumentsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'documents' => ['required', 'array', 'list', 'max:'.(2 * ArchiveStorage::maxUploads())],
            'documents.*.type' => ['required', 'string', 'max:200'],
            'documents.*.name' => ['required', 'string', 'max:300'],
            'documents.*.date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.ArchiveClock::today()],
            'documents.*.is_paper' => ['required', 'boolean'],
            'documents.*.folios' => ['exclude_unless:documents.*.is_paper,1', 'required', 'integer', 'between:1,99999'],
            'documents.*.upload' => ['exclude_if:documents.*.is_paper,1', 'required', 'file'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'documents.required' => 'Agregue por lo menos un documento.',
            'documents.max' => 'Son demasiados documentos para un solo envío: agréguelos por partes.',
            'documents.*.date.before_or_equal' => 'Documento :position: la fecha no puede ser futura.',
            'documents.*.folios.*' => 'Documento :position: escriba los folios, uno o más.',
            'documents.*.upload.*' => 'Documento :position: no se recibió el archivo. Puede pesar más de lo permitido, o son demasiados a la vez.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['documents.*.type' => 'tipo documental del documento :position', 'documents.*.name' => 'nombre del documento :position', 'documents.*.date' => 'fecha del documento :position'];
    }

    /**
     * @return list<DocumentForm>
     */
    public function documents(): array
    {
        return array_map(fn (array $row): array => [
            'type' => $row['type'], 'name' => $row['name'], 'date' => $row['date'], 'folios' => (int) ($row['folios'] ?? 0),
            'upload' => ($row['upload'] ?? null) instanceof UploadedFile ? $row['upload'] : null,
        ], $this->validated('documents'));
    }
}
