<?php

namespace App\Exceptions;

use RuntimeException;

class FlashableRuntimeException extends RuntimeException {
    protected $label;

    public function __construct($message, $label) {
        parent::__construct($message);
        $this->label = $label;
    }

    public function getLabel() {
        return $this->label;
    }
}
