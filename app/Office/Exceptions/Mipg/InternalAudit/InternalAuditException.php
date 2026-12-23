<?php

namespace App\Office\Exceptions\Mipg\InternalAudit;

use App\Exceptions\TranslatableException;

/**
 * An internal audit rule refused what was asked. Keys are relative to
 * `exceptions.office.internal_audit`.
 */
class InternalAuditException extends TranslatableException
{
    /**
     * @param  array<string, mixed>  $params
     */
    public function __construct(string $key, array $params = [])
    {
        parent::__construct('exceptions.office.internal_audit.'.$key, $params);
    }
}
