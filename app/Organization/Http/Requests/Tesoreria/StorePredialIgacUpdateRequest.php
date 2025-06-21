<?php

namespace App\Organization\Http\Requests\Tesoreria;

use Illuminate\Foundation\Http\FormRequest;

class StorePredialIgacUpdateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'in:r1,res'],
            'file' => ['required', 'file', 'mimes:txt']
        ];
    }
}
