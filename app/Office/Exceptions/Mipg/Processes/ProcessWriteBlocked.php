<?php

namespace App\Office\Exceptions\Mipg\Processes;

use App\Exceptions\TranslatableException;
use Throwable;

/**
 * A process could not be written: Financiero did not answer or refused it.
 * Nothing was written in AMS. Keys are relative to
 * `exceptions.office.processes`.
 */
class ProcessWriteBlocked extends TranslatableException
{
    /**
     * @param  array<string, mixed>  $params
     */
    public function __construct(string $key, array $params = [], ?Throwable $previous = null)
    {
        parent::__construct('exceptions.office.processes.'.$key, $params, $previous);
    }
}
