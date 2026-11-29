<?php

namespace App\Pricing;

use InvalidArgumentException;

final readonly class TokenRange
{
    public function __construct(public int $min, public int $max)
    {
        if ($min < 0 || $min > $max) {
            throw new InvalidArgumentException("Invalid token range [{$min}, {$max}].");
        }
    }
}
