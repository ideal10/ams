<?php

namespace Tests\Private\Unit;

use Tests\TenantTestCase;

class HelperFunctionTest extends TenantTestCase
{
    public function test_str_censor_censors_each_word_by_default(): void
    {
        $this->assertSame('Joh* Doe', str_censor('John Doe'));
    }

    public function test_str_censor_can_keep_trailing_characters(): void
    {
        $this->assertSame('******7890', str_censor('1234567890', words: false, uncensored: -4));
    }

    public function test_currency_round_uses_business_ceiling_rule(): void
    {
        $this->assertSame(11.0, currency_round(10.01));
        $this->assertSame(10.0, currency_round(10.0));
    }
}
