<?php

namespace App\Private\Http\Requests\Treasury;

/**
 * Same shape as a new draft; the proof document is only replaced when sent.
 */
class UpdatePropertyMutationRequest extends StorePropertyMutationRequest
{
    /**
     * @return list<string>
     */
    protected function documentRules(): array
    {
        return ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'];
    }
}
