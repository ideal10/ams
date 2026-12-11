<?php

namespace App\Http\Requests;

use App\Site\Support\Icons;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateServiceRequest extends FormRequest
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
            'description' => ['required', 'string'],
            'svg' => ['required', Rule::in(Icons::keys())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'svg.required' => __('Elige un icono para el servicio.'),
            'svg.in' => __('Elige uno de los iconos de la galería.'),
        ];
    }
}
