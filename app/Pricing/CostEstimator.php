<?php

namespace App\Pricing;

use App\Pixelforge\Data\PricingData;

/**
 * Works out the cheapest and dearest a generation can be, from the token rules on /v1/pricing.
 * The maximum is what we reserve from the user's balance, so an actual cost can never exceed it.
 */
final class CostEstimator
{
    private const int BPS = 10_000;

    public function __construct(private readonly CostCalculator $calculator) {}

    public function estimate(GenerationSpec $spec, PricingData $pricing, int $markupBps): CostEstimate
    {
        $text = $this->textTokens($spec, $pricing);
        $image = $spec->referenceImageCount * $pricing->tokensPerReferenceImage;
        $output = $pricing->outputTokens($spec->quality, $spec->size);
        $reasoning = $pricing->reasoningTokens($spec->quality);

        $min = $this->calculator->providerCost(new TokenUsage($text->min, $image, $output, $reasoning->min), $pricing->rates);
        $max = $this->calculator->providerCost(new TokenUsage($text->max, $image, $output, $reasoning->max), $pricing->rates);

        return new CostEstimate(
            inputTextTokens: $text,
            inputImageTokens: $image,
            outputTokens: $output,
            reasoningTokens: $reasoning,
            providerCostMin: $min,
            providerCostMax: $max,
            chargeMin: $this->calculator->charge($min, $markupBps),
            chargeMax: $this->calculator->charge($max, $markupBps),
            rates: $pricing->rates,
            markupBps: $markupBps,
        );
    }

    /**
     * ceil(characters / 4), then widened by the documented variance: the upper bound rounds up
     * and the lower bound rounds down, so the real count always falls inside.
     */
    private function textTokens(GenerationSpec $spec, PricingData $pricing): TokenRange
    {
        $perToken = $pricing->charactersPerTextToken;
        $estimate = intdiv($spec->promptCharacters() + $perToken - 1, $perToken);
        $variance = $pricing->textTokenVarianceBps;

        return new TokenRange(
            intdiv($estimate * (self::BPS - $variance), self::BPS),
            intdiv($estimate * (self::BPS + $variance) + self::BPS - 1, self::BPS),
        );
    }
}
