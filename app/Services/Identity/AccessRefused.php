<?php

namespace App\Services\Identity;

use App\Exceptions\TranslatableException;

/**
 * An operator's decision about someone's access that cannot be made, and
 * why; the Admin shows it as its error message.
 */
class AccessRefused extends TranslatableException {}
