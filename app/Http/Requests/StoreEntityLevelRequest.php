<?php

namespace App\Http\Requests;

use App\Models\EntityLevel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEntityLevelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $level = $this->route('entity_level');

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('entity_levels', 'name')->ignore($level instanceof EntityLevel ? $level : null)],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
        ];
    }
}
