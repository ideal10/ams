<?php

namespace App\Http\Requests;

use App\FinancieroModules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateHelpModuleRequest extends FormRequest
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
            'financiero_module_id' => ['nullable', 'integer', Rule::in(FinancieroModules::ids()), Rule::unique('help_modules')->ignore($this->route('help_module'))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'financiero_module_id.in' => __('Elige uno de los módulos de financiero.'),
            'financiero_module_id.unique' => __('Otro módulo de ayuda ya corresponde a ese módulo de financiero.'),
        ];
    }
}
