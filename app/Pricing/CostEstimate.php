<?php

namespace App\Pricing;

use App\Money\Rates;
use App\Money\Usd;

/**
 * The range a generation can cost. Image and output tokens are exact; prompt text and
 * reasoning tokens are only known after completion, so they are ranges.
 */
final readonly class CostEstimate
{
    public function __construct(
        public TokenRange $inputTextTokens,
        public int $inputImageTokens,
        public int $outputTokens,
        public TokenRange $reasoningTokens,
        public Usd $providerCostMin,
        public Usd $providerCostMax,
        public Usd $chargeMin,
        public Usd $chargeMax,
        public Rates $rates,
        public int $markupBps,
    ) {}
}
