<?php

namespace App\Enums;

use App\Money\Usd;

/**
 * The fixed Buy credits options. The server owns the amounts, so a request can't buy an arbitrary value.
 */
enum CreditPack: int
{
    case Five = 5;
    case Ten = 10;
    case TwentyFive = 25;

    public function amount(): Usd
    {
        return Usd::nano($this->value * Usd::NANO_PER_DOLLAR);
    }
}
