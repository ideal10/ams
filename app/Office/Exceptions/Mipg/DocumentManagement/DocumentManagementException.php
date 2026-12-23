<?php

namespace App\Office\Exceptions\Mipg\DocumentManagement;

use App\Exceptions\TranslatableException;

/**
 * An archive rule refused what was asked. Keys are relative to
 * `exceptions.office.document_management`.
 */
class DocumentManagementException extends TranslatableException
{
    /**
     * @param  array<string, mixed>  $params
     */
    public function __construct(string $key, array $params = [])
    {
        parent::__construct('exceptions.office.document_management.'.$key, $params);
    }
}
