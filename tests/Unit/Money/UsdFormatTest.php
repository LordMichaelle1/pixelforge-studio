<?php

use App\Money\Usd;

it('rounds costs up and balances down for display', function (string $amount, int $places, bool $up, string $expected) {
    expect(Usd::fromDecimalString($amount)->format($places, $up))->toBe($expected);
})->with([
    'cost rounds up' => ['0.467343750', 4, true, '$0.4674'],
    'balance rounds down' => ['0.467343750', 4, false, '$0.4673'],
    'exact stays exact' => ['0.381800000', 4, true, '$0.3818'],
    'one nanodollar still rounds up' => ['0.000000001', 4, true, '$0.0001'],
    'whole dollars' => ['25', 0, false, '$25'],
    'two places' => ['10', 2, false, '$10.00'],
    'negative balance rounds away from credit' => ['-0.100000001', 4, false, '-$0.1001'],
    'zero' => ['0', 4, true, '$0.0000'],
]);
