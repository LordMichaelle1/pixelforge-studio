<?php

use App\Money\Rates;
use App\Money\Usd;
use App\Pricing\CostCalculator;
use App\Pricing\TokenUsage;

function docsRates(): Rates
{
    return Rates::fromProvider(pricingPayload()['rates']);
}

it('matches the cost in the docs usage sample', function () {
    $usage = TokenUsage::fromProvider([
        'input_text_tokens' => 41,
        'input_image_tokens' => 0,
        'output_tokens' => 3300,
        'reasoning_tokens' => 2950,
        'total_tokens' => 6291,
    ]);

    expect((new CostCalculator)->providerCost($usage, docsRates())->toDecimalString())->toBe('0.169080000');
});

it('matches the docs worked example and adds exactly 25%', function () {
    $calculator = new CostCalculator;
    $cost = $calculator->providerCost(new TokenUsage(115, 1530, 6450, 8000), docsRates());

    expect($cost->toDecimalString())->toBe('0.373875000')
        ->and($calculator->charge($cost, 2500)->toDecimalString())->toBe('0.467343750');
});

it('rounds the marked-up charge up by less than one nanodollar', function (int $cost, int $charge) {
    expect((new CostCalculator)->charge(Usd::nano($cost), 2500)->nano)->toBe($charge);
})->with([
    'exact quarter' => [4, 5],
    'one nano becomes 1.25' => [1, 2],
    'three nano becomes 3.75' => [3, 4],
    'zero' => [0, 0],
]);

it('applies whatever markup it is given', function () {
    expect((new CostCalculator)->charge(Usd::nano(1_000), 0)->nano)->toBe(1_000)
        ->and((new CostCalculator)->charge(Usd::nano(1_000), 10_000)->nano)->toBe(2_000);
});

it('refuses negative costs and markups', function (int $cost, int $markup) {
    (new CostCalculator)->charge(Usd::nano($cost), $markup);
})->throws(InvalidArgumentException::class)->with([
    'negative cost' => [-1, 2500],
    'negative markup' => [100, -1],
]);

it('refuses usage that is missing a count', function () {
    TokenUsage::fromProvider(['input_text_tokens' => 41, 'input_image_tokens' => 0, 'output_tokens' => 3300]);
})->throws(InvalidArgumentException::class);
