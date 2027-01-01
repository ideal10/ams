<?php

namespace App\Services\Identity;

use RuntimeException;

/**
 * An entity's Financiero could not be asked about its users. The message is
 * for the log and the console, and never holds what was sent.
 */
class FinancieroUnavailable extends RuntimeException {}
