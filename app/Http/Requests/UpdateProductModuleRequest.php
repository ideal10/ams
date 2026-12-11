<?php

namespace App\Http\Requests;

use App\Site\Support\Icons;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductModuleRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'icon' => ['required', Rule::in(Icons::keys())],
            'wide' => ['boolean'],
            'content' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'icon.required' => __('Elige un icono para el componente.'),
            'icon.in' => __('Elige uno de los iconos de la galería.'),
        ];
    }
}
