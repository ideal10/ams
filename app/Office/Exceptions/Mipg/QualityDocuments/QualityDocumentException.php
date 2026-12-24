<?php

namespace App\Office\Exceptions\Mipg\QualityDocuments;

use App\Exceptions\TranslatableException;
use Throwable;

/**
 * A rule of the quality documents refused what was asked. Keys are relative
 * to `exceptions.office.quality_documents`.
 */
class QualityDocumentException extends TranslatableException
{
    /**
     * @param  array<string, mixed>  $params
     */
    public function __construct(string $key, array $params = [], ?Throwable $previous = null)
    {
        parent::__construct('exceptions.office.quality_documents.'.$key, $params, $previous);
    }
}
