<?php

namespace App\Office\Exceptions\Treasury\IcaTax;

use App\Exceptions\TranslatableException;

/**
 * An ICA action was refused: a feature it needs is off, the declaration is
 * not in a state that allows it, or another version is already in force.
 * Nothing was written.
 */
class IcaTaxRefused extends TranslatableException {}
