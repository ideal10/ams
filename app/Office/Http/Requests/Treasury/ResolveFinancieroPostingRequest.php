<?php

namespace App\Office\Http\Requests\Treasury;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Staff confirming they booked a posting in Financiero by hand, with what
 * they booked it as.
 */
class ResolveFinancieroPostingRequest extends FormRequest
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
        return [
            'financiero_reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
