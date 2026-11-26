<?php

namespace App\Private\Http\Requests\Treasury;

use App\Enums\IdType;
use App\Private\Enums\Treasury\PropertyMutationOperation;
use App\Private\Models\Treasury\PropertyTax\EconomicDestination;
use App\Private\Models\Treasury\PropertyType;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationValidator;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shape of a property mutation draft. Only types and structure are checked
 * here, so incomplete drafts can be saved; the business rules are reported by
 * PropertyMutationValidator when the draft is validated.
 */
class StorePropertyMutationRequest extends FormRequest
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
            'document' => $this->documentRules(),
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.operation' => ['required', Rule::enum(PropertyMutationOperation::class)],
            'lines.*.cadastral_code' => ['required', 'string', $this->cadastralCodeLengthRule()],
            'lines.*.fiscal_year' => ['required', 'integer', 'digits:4'],
            'lines.*.address' => ['nullable', 'string', 'max:500'],
            'lines.*.appraisal_value' => ['nullable', 'numeric', 'max:99999999999999999'],
            'lines.*.hectares' => ['nullable', 'numeric', 'max:999999999'],
            'lines.*.square_meters' => ['nullable', 'numeric', 'max:999999999'],
            'lines.*.built_area' => ['nullable', 'numeric', 'max:999999999'],
            'lines.*.stratum' => ['nullable', 'integer', 'between:0,9'],
            'lines.*.rate_per_mille' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'lines.*.property_type_id' => ['nullable', 'integer', Rule::exists(PropertyType::class, 'id')],
            'lines.*.economic_destination_code' => ['nullable', 'string', 'max:10'],
            'lines.*.economic_destination_id' => ['nullable', 'integer', Rule::exists(EconomicDestination::class, 'id')],
            'lines.*.owners' => ['nullable', 'array', 'max:50'],
            'lines.*.owners.*.order' => ['required', 'integer', 'min:1'],
            'lines.*.owners.*.name' => ['nullable', 'string', 'max:255'],
            'lines.*.owners.*.identification_type' => ['required', Rule::enum(IdType::class)],
            'lines.*.owners.*.identification_number' => ['nullable', 'string', 'max:30'],
            'lines.*.owners.*.is_main' => ['boolean'],
        ];
    }

    /**
     * Inscribed lines need a cadastral code of exactly 25 characters; cancelled lines are unrestricted
     * because legacy rows may have other lengths.
     */
    protected function cadastralCodeLengthRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $index = explode('.', $attribute)[1] ?? null;
            $operation = $this->input("lines.{$index}.operation");

            if ($operation === PropertyMutationOperation::INSCRIBE->value
                && is_string($value)
                && mb_strlen($value) !== PropertyMutationValidator::INSCRIBED_CADASTRAL_CODE_LENGTH) {
                $fail('validation.size.string')->translate(['size' => PropertyMutationValidator::INSCRIBED_CADASTRAL_CODE_LENGTH]);
            }
        };
    }

    /**
     * @return list<string>
     */
    protected function documentRules(): array
    {
        return ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'document' => 'documento soporte',
            'lines' => 'líneas',
            'lines.*.operation' => 'operación',
            'lines.*.cadastral_code' => 'código catastral',
            'lines.*.fiscal_year' => 'vigencia',
            'lines.*.address' => 'dirección',
            'lines.*.appraisal_value' => 'avalúo',
            'lines.*.hectares' => 'hectáreas',
            'lines.*.square_meters' => 'metros cuadrados',
            'lines.*.built_area' => 'área construida',
            'lines.*.stratum' => 'estrato',
            'lines.*.rate_per_mille' => 'tasa por mil',
            'lines.*.property_type_id' => 'tipo de predio',
            'lines.*.economic_destination_code' => 'código de destino económico',
            'lines.*.economic_destination_id' => 'destino económico',
            'lines.*.owners.*.order' => 'orden',
            'lines.*.owners.*.name' => 'nombre',
            'lines.*.owners.*.identification_type' => 'tipo de documento',
            'lines.*.owners.*.identification_number' => 'número de documento',
        ];
    }
}
