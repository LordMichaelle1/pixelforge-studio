<?php

use App\Pixelforge\Data\UsageReport;
use App\Pixelforge\InvalidProviderResponse;

it('parses the docs usage example exactly', function () {
    $report = UsageReport::fromArray(usagePayload('2026-11-01', '2026-11-02', [
        '2026-11-01' => ['generations' => 3, 'input_text_tokens' => 41, 'output_tokens' => 3300, 'reasoning_tokens' => 2950, 'cost_usd' => '0.169080000'],
    ]));

    $day = $report->day('2026-11-01');
    expect($day?->generations)->toBe(3)
        ->and($day?->reasoningTokens)->toBe(2950)
        ->and($day?->cost->toDecimalString())->toBe('0.169080000')
        ->and($report->day('2026-11-02')?->cost->isZero())->toBeTrue()
        ->and($report->day('2026-11-03'))->toBeNull();
});

it('rejects usage it could not compare exactly', function (Closure $break) {
    $payload = usagePayload('2026-11-01', '2026-11-01');
    $break($payload);

    expect(fn () => UsageReport::fromArray($payload))->toThrow(InvalidProviderResponse::class);
})->with([
    'cost as a float' => [function (array &$p) {
        $p['data'][0]['cost_usd'] = 0.16908;
    }],
    'cost with too many places' => [function (array &$p) {
        $p['data'][0]['cost_usd'] = '0.1690800001';
    }],
    'count as a string' => [function (array &$p) {
        $p['data'][0]['generations'] = '3';
    }],
    'missing date' => [function (array &$p) {
        unset($p['data'][0]['date']);
    }],
    'no total' => [function (array &$p) {
        unset($p['total']);
    }],
]);
