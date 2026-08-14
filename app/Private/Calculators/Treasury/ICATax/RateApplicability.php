<?php

namespace App\Private\Calculators\Treasury\ICATax;

/**
 * Which of the three declaration components (industria / avisos y tableros /
 * sobretasa bomberil) a discount or interest percentage applies to. Mirrors
 * legacy `tesoparametros.desindustria/desavisos/desbomberil` (discount) and
 * `intindustria/intavisos/intbomberil` (interest) — municipal toggles, not
 * per-Concept catalog flags. `percentage` is the corresponding declaration
 * input (`id36p` for discount, `id37p` for interest in teso-industria.php).
 */
readonly class RateApplicability
{
    public function __construct(
        public bool $industria,
        public bool $billboard,
        public bool $fireDepartment,
        public ?float $percentage,
    ) {}
}
