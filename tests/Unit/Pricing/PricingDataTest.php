<?php

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Pixelforge\Data\PricingData;
use App\Pixelforge\InvalidProviderResponse;

it('reads the token rules from the docs sample', function () {
    $pricing = docsPricing();

    expect($pricing->charactersPerTextToken)->toBe(4)
        ->and($pricing->textTokenVarianceBps)->toBe(1500)
        ->and($pricing->tokensPerReferenceImage)->toBe(765)
        ->and($pricing->outputTokens(ImageQuality::Medium, ImageSize::Portrait))->toBe(1650)
        ->and($pricing->reasoningTokens(ImageQuality::Medium)->min)->toBe(200)
        ->and($pricing->reasoningTokens(ImageQuality::Medium)->max)->toBe(2000)
        ->and($pricing->toArray())->toBe(pricingPayload());
});

it('rejects a malformed pricing response', function (Closure $break) {
    $payload = pricingPayload();
    $break($payload);

    PricingData::fromArray($payload);
})->throws(InvalidProviderResponse::class)->with([
    'no rates' => [function (array &$p) {
        unset($p['rates']);
    }],
    'rate too precise' => [function (array &$p) {
        $p['rates']['output_tokens'] = '40.0001';
    }],
    'missing size' => [function (array &$p) {
        unset($p['tokens']['output']['high']['1536x1024']);
    }],
    'reasoning min above max' => [function (array &$p) {
        $p['tokens']['reasoning']['low'] = ['min' => 600, 'max' => 500];
    }],
    'variance as string' => [function (array &$p) {
        $p['tokens']['text_token_variance'] = '0.15';
    }],
    'variance of 100%' => [function (array &$p) {
        $p['tokens']['text_token_variance'] = 1;
    }],
    'zero characters per token' => [function (array &$p) {
        $p['tokens']['characters_per_text_token'] = 0;
    }],
    'negative tokens' => [function (array &$p) {
        $p['tokens']['per_reference_image'] = -765;
    }],
]);
