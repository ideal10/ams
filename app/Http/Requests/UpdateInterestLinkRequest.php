<?php

namespace App\Http\Requests;

use App\Site\Models\InterestLink;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

class UpdateInterestLinkRequest extends FormRequest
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
        /** @var InterestLink $link */
        $link = $this->route('interest_link');

        return [
            'title' => ['required', 'string', 'max:255'],
            'link_type' => ['required', 'in:external,file'],
            'url' => ['required_if:link_type,external', 'nullable', 'url', 'max:2048'],
            'file' => [Rule::requiredIf(fn (): bool => $this->input('link_type') === 'file' && ! $link->isFile()), 'nullable', File::types(['xlsx', 'xls', 'csv', 'pdf', 'doc', 'docx', 'zip'])->max('200mb')],
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            // Changing an external link to a file: without an upload it would silently stay external.
            'file.required' => __('Para cambiar el enlace a archivo, sube el archivo.'),
        ];
    }
}
