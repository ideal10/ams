<?php

namespace App\Services\Identity;

use RuntimeException;

/**
 * An authorization code that may not be redeemed (`invalid_grant`, RFC 6749
 * §5.2). The message is the `error_description`.
 */
class InvalidGrant extends RuntimeException {}
