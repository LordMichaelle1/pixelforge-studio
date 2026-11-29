<?php

namespace App\Money;

use UnexpectedValueException;

final class UnsupportedRatePrecision extends UnexpectedValueException
{
    public static function for(string $tokenType, string $rate): self
    {
        return new self("Rate [{$rate}] for [{$tokenType}] is not a whole number of nanodollars per token.");
    }
}
