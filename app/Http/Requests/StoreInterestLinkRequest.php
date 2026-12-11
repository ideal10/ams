<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

class StoreInterestLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'link_type' => ['required', 'in:external,file'],
            'url' => ['required_if:link_type,external', 'nullable', 'url', 'max:2048'],
            'file' => ['required_if:link_type,file', 'nullable', File::types(['xlsx', 'xls', 'csv', 'pdf', 'doc', 'docx', 'zip'])->max('200mb')],
            'active' => ['boolean'],
        ];
    }
}
