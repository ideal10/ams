<?php

namespace App\Http\Requests;

class UpdatePublicationRequest extends StorePublicationRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'remove_image' => ['boolean']];
    }
}
