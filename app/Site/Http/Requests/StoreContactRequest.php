<?php

namespace App\Site\Http\Requests;

use App\Site\Models\PrivacyPolicyVersion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The Site's contact form. Field names stay Spanish (they are the public
 * form's), ContactController maps them to the message's columns.
 */
class StoreContactRequest extends FormRequest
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
            'nombre' => ['required', 'string', 'max:100'],
            'apellido' => ['required', 'string', 'max:100'],
            'entidad' => ['required', 'string', 'max:150'],
            'telefono' => ['required', 'string', 'max:30'],
            'email' => ['required', 'email', 'max:255'],
            'message' => ['nullable', 'string', 'max:5000'],
            // Honeypot: hidden from people, so only bots fill it in.
            'website' => ['prohibited'],
            // When the page was opened, signed (App\Site\Support\ContactSpamFilter).
            // Missing or forged is handled there, silently, not as an error.
            'form_token' => ['nullable', 'string', 'max:1000'],
            // The sender must accept the data policy. privacy_version is the
            // one shown on the page they sent from: published and not withdrawn.
            'privacy' => ['accepted'],
            'privacy_version' => ['required', 'integer', Rule::exists(PrivacyPolicyVersion::class, 'number')->whereNotNull('published_at')->whereNull('withdrawn_at')],
        ];
    }

    /**
     * Without a data policy in force (none published yet, or the last one
     * withdrawn) the form is closed: no personal data without consent
     * (Ley 1581). The page shows it closed; this stops anything sent anyway.
     */
    protected function prepareForValidation(): void
    {
        if (! PrivacyPolicyVersion::current()) {
            throw ValidationException::withMessages([
                'form' => 'El formulario no está disponible en este momento. Escríbenos por WhatsApp o llámanos.',
            ]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nombre' => 'nombre',
            'apellido' => 'apellido',
            'entidad' => 'entidad',
            'telefono' => 'teléfono',
            'email' => 'correo electrónico',
            'message' => 'mensaje',
            'privacy' => 'autorización de tratamiento de datos',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'privacy.accepted' => 'Para enviar el mensaje debes autorizar el tratamiento de tus datos personales.',
        ];
    }
}
