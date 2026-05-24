<?php

namespace App;

use Stancl\Tenancy\Contracts\UniqueIdentifierGenerator;
use Symfony\Component\Uid\Ulid;

class UlidGenerator implements UniqueIdentifierGenerator
{
    public static function generate($model): string
    {
        return strtolower(Ulid::generate());
    }
}
