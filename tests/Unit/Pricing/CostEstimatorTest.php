<?php

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Pricing\CostCalculator;
use App\Pricing\CostEstimator;
use App\Pricing\GenerationSpec;
use App\Pricing\TokenUsage;

function estimator(): CostEstimator
{
    return new CostEstimator(new CostCalculator);
}

it('reproduces the docs worked example', function () {
    $spec = new GenerationSpec(str_repeat('a', 400), ImageSize::Landscape, ImageQuality::High, referenceImageCount: 2);

    $estimate = estimator()->estimate($spec, docsPricing(), 2500);

    expect($estimate->inputTextTokens->min)->toBe(85)
        ->and($estimate->inputTextTokens->max)->toBe(115)
        ->and($estimate->inputImageTokens)->toBe(1530)
        ->and($estimate->outputTokens)->toBe(6450)
        ->and($estimate->reasoningTokens->max)->toBe(8000)
        ->and($estimate->providerCostMin->toDecimalString())->toBe('0.286225000')
        ->and($estimate->providerCostMax->toDecimalString())->toBe('0.373875000')
        ->and($estimate->chargeMin->toDecimalString())->toBe('0.357781250')
        ->and($estimate->chargeMax->toDecimalString())->toBe('0.467343750');
});

it('rounds the text range outward for short prompts', function () {
    // 9 characters: ceil(9 / 4) = 3 tokens, so the range is floor(2.55) to ceil(3.45).
    $estimate = estimator()->estimate(new GenerationSpec('a red fox', ImageSize::Square, ImageQuality::Low), docsPricing(), 2500);

    expect($estimate->inputTextTokens->min)->toBe(2)
        ->and($estimate->inputTextTokens->max)->toBe(4)
        ->and($estimate->providerCostMin->toDecimalString())->toBe('0.011210000')
        ->and($estimate->providerCostMax->toDecimalString())->toBe('0.017470000')
        ->and($estimate->chargeMax->toDecimalString())->toBe('0.021837500');
});

it('counts Unicode characters, not bytes', function () {
    // Four emoji are 16 bytes but 4 characters: one estimated token.
    $estimate = estimator()->estimate(new GenerationSpec('🎨🎨🎨🎨', ImageSize::Square, ImageQuality::Low), docsPricing(), 2500);

    expect($estimate->inputTextTokens->max)->toBe(2);
});

it('always contains the real cost', function (ImageQuality $quality, ImageSize $size, int $characters, int $references) {
    $pricing = docsPricing();
    $estimate = estimator()->estimate(new GenerationSpec(str_repeat('x', $characters), $size, $quality, $references), $pricing, 2500);

    // The real text count is an integer within 15% of ceil(characters / 4), so these are its extremes.
    $tokens = intdiv($characters + 3, 4);
    $realTextMin = intdiv($tokens * 85 + 99, 100);
    $realTextMax = intdiv($tokens * 115, 100);
    $reasoning = $pricing->reasoningTokens($quality);
    $image = $references * 765;
    $output = $pricing->outputTokens($quality, $size);
    $calculator = new CostCalculator;

    $cheapest = $calculator->providerCost(new TokenUsage($realTextMin, $image, $output, $reasoning->min), $pricing->rates);
    $dearest = $calculator->providerCost(new TokenUsage($realTextMax, $image, $output, $reasoning->max), $pricing->rates);

    expect($estimate->providerCostMin->compare($cheapest))->toBeLessThanOrEqual(0)
        ->and($estimate->providerCostMax->compare($dearest))->toBeGreaterThanOrEqual(0)
        ->and($estimate->chargeMax->compare($calculator->charge($dearest, 2500)))->toBeGreaterThanOrEqual(0);
})->with(ImageQuality::cases())->with(ImageSize::cases())->with([1, 7, 400, 4000])->with([0, 4]);

it('carries the rates and markup it was priced with', function () {
    $estimate = estimator()->estimate(new GenerationSpec('a red fox', ImageSize::Square, ImageQuality::Low), docsPricing(), 2500);

    expect($estimate->rates->toArray())->toBe(pricingPayload()['rates'])
        ->and($estimate->markupBps)->toBe(2500);
});
