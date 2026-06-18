<?php

namespace App\Shared\Enums;

enum PiiMaskType: string
{
    /** Replace the entire value with '***'. */
    case FULL = 'full';

    /** Show only the last 4 characters, prefix with '***-'. Example: '***-1234'. */
    case PARTIAL_END = 'partial_end';

    /** Show only the first 3 characters, suffix with '***'. Example: 'JOS***'. */
    case PARTIAL_START = 'partial_start';
}
