<?php

namespace App\Services\Identity;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Who a limit by address counts: the IPv4 address, or the /64 network of an
 * IPv6 one, because anyone with IPv6 can change address inside theirs at will.
 */
class ClientNetwork
{
    public static function of(Request $request): string
    {
        return IpUtils::anonymize((string) $request->ip(), 0, 8);
    }
}
