<?php

use App\Money\Usd;

it('parses and prints exact decimals', function (string $input, int $nano, string $printed) {
    $amount = Usd::fromDecimalString($input);

    expect($amount->nano)->toBe($nano)
        ->and($amount->toDecimalString())->toBe($printed);
})->with([
    'provider cost' => ['0.046125000', 46_125_000, '0.046125000'],
    'rate' => ['12.50', 12_500_000_000, '12.500000000'],
    'one nanodollar' => ['0.000000001', 1, '0.000000001'],
    'zero' => ['0', 0, '0.000000000'],
    'negative' => ['-0.5', -500_000_000, '-0.500000000'],
    'largest whole part' => ['999999999.999999999', 999_999_999_999_999_999, '999999999.999999999'],
]);

it('rejects anything that is not an exact decimal', function (string $input) {
    Usd::fromDecimalString($input);
})->throws(InvalidArgumentException::class)->with([
    'empty' => [''],
    'scientific' => ['1e3'],
    'ten places' => ['0.1234567891'],
    'thousands separator' => ['1,000'],
    'padded' => [' 1'],
    'no whole part' => ['.5'],
    'trailing point' => ['1.'],
    'too large' => ['1234567890'],
    'words' => ['five'],
]);

it('does arithmetic without floats', function () {
    $a = Usd::fromDecimalString('0.1');
    $b = Usd::fromDecimalString('0.2');

    expect($a->plus($b)->toDecimalString())->toBe('0.300000000')
        ->and($a->minus($b)->toDecimalString())->toBe('-0.100000000')
        ->and($a->minus($b)->isNegative())->toBeTrue()
        ->and($a->negate()->nano)->toBe(-100_000_000)
        ->and($a->compare($b))->toBe(-1)
        ->and($b->greaterThan($a))->toBeTrue()
        ->and($a->plus($b)->equals(Usd::fromDecimalString('0.3')))->toBeTrue()
        ->and(Usd::zero()->isZero())->toBeTrue();
});

it('serialises to JSON as a string of nanodollars', function () {
    expect(json_encode(['amount' => Usd::nano(9_007_199_254_740_993)]))
        ->toBe('{"amount":"9007199254740993"}');
});
