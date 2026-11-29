<?php

use App\Money\Rates;
use App\Money\UnsupportedRatePrecision;

function quotedRates(array $overrides = []): array
{
    return array_merge([
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '40.00',
        'reasoning_tokens' => '12.50',
    ], $overrides);
}

it('converts per-million quotes to exact nanodollars per token', function () {
    $rates = Rates::fromProvider(quotedRates());

    expect($rates->inputTextNano)->toBe(5_000)
        ->and($rates->inputImageNano)->toBe(10_000)
        ->and($rates->outputNano)->toBe(40_000)
        ->and($rates->reasoningNano)->toBe(12_500);
});

it('keeps the quoted strings for storage', function () {
    expect(Rates::fromProvider(quotedRates(['extra' => '1.00']))->toArray())->toBe(quotedRates());
});

it('accepts a rate of one nanodollar per token', function () {
    expect(Rates::fromProvider(quotedRates(['output_tokens' => '0.001']))->outputNano)->toBe(1);
});

it('refuses a rate that would need a fraction of a nanodollar per token', function () {
    Rates::fromProvider(quotedRates(['reasoning_tokens' => '0.0015']));
})->throws(UnsupportedRatePrecision::class);

it('refuses a negative rate', function () {
    Rates::fromProvider(quotedRates(['output_tokens' => '-40.00']));
})->throws(UnsupportedRatePrecision::class);

it('refuses missing or non-string rates', function (array $rates) {
    Rates::fromProvider($rates);
})->throws(InvalidArgumentException::class)->with([
    'missing' => [array_diff_key(quotedRates(), ['output_tokens' => true])],
    'float' => [quotedRates(['output_tokens' => 40.0])],
]);
