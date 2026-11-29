<?php

namespace App\Pricing;

use App\Money\Rates;
use App\Money\Usd;
use InvalidArgumentException;

final class CostCalculator
{
    private const int BPS = 10_000;

    /**
     * What Pixelforge bills: exact, never rounded.
     */
    public function providerCost(TokenUsage $usage, Rates $rates): Usd
    {
        return Usd::nano(
            $usage->inputText * $rates->inputTextNano
            + $usage->inputImage * $rates->inputImageNano
            + $usage->output * $rates->outputNano
            + $usage->reasoning * $rates->reasoningNano,
        );
    }

    /**
     * What the user pays. The markup is applied once to the whole cost, so this is the only
     * rounding point; it rounds up, by less than one nanodollar.
     */
    public function charge(Usd $providerCost, int $markupBps): Usd
    {
        if ($providerCost->isNegative() || $markupBps < 0) {
            throw new InvalidArgumentException('Cost and markup must not be negative.');
        }

        $numerator = $providerCost->nano * (self::BPS + $markupBps);

        return Usd::nano(intdiv($numerator + self::BPS - 1, self::BPS));
    }
}
