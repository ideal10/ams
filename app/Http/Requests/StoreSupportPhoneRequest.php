<?php

namespace App\Http\Requests;

use App\Site\Models\SupportPhone;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreSupportPhoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Accept the number however it is typed; store only its 10 digits. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('number'))) {
            $this->merge(['number' => SupportPhone::normalizeNumber($this->input('number'))]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'number' => ['required', 'string', 'regex:/^(3\d{9}|60\d{8})$/'],
            'type' => ['required', 'in:whatsapp,dial', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value === 'whatsapp' && ! SupportPhone::isMobileNumber((string) $this->input('number'))) {
                    $fail(__('WhatsApp solo funciona con celulares (números que empiezan por 3). Para un fijo elige «Llamada».'));
                }
            }],
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'number.regex' => __('Escribe un número colombiano de 10 dígitos: celular (3xx xxx xxxx) o fijo (60x xxx xxxx).'),
        ];
    }
}
