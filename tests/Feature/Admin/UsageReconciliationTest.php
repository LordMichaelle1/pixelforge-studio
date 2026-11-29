<?php

use App\Pixelforge\Data\UsageReport;
use App\Reports\UsageReconciliation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    fakePricing();
    $user = fundedUser('5.00');
    succeedAt(createGeneration($user), '2026-11-04T10:00:00Z');
    succeedAt(createGeneration($user), '2026-11-04T23:59:59Z');
});

/** What Pixelforge would report for the two docs-example generations on the 4th. */
function matchingDay(array $overrides = []): array
{
    return [...[
        'generations' => 2,
        'input_text_tokens' => 24,
        'input_image_tokens' => 1530,
        'output_tokens' => 12900,
        'reasoning_tokens' => 6368,
        'cost_usd' => '0.611020000',
    ], ...$overrides];
}

function reconcile(array $days): array
{
    return app(UsageReconciliation::class)->compare(
        CarbonImmutable::parse('2026-11-03', 'UTC'),
        CarbonImmutable::parse('2026-11-04', 'UTC'),
        UsageReport::fromArray(usagePayload('2026-11-03', '2026-11-04', $days)),
    );
}

it('matches Pixelforge to the nanodollar when the records agree', function () {
    $result = reconcile(['2026-11-04' => matchingDay()]);

    expect($result['matches'])->toBeTrue()
        ->and($result['mismatched_days'])->toBe(0)
        ->and($result['days'][0]['ours']['cost_usd'])->toBe('0.611020000')
        ->and($result['days'][0]['pixelforge']['cost_usd'])->toBe('0.611020000')
        ->and($result['days'][1]['matches'])->toBeTrue(); // the empty 3rd matches Pixelforge's zero row
});

it('flags any difference at all', function (array $theirs) {
    $result = reconcile(['2026-11-04' => matchingDay($theirs)]);

    expect($result['matches'])->toBeFalse()
        ->and($result['mismatched_days'])->toBe(1)
        ->and($result['days'][0]['matches'])->toBeFalse();
})->with([
    'one nanodollar more' => [['cost_usd' => '0.611020001']],
    'one generation fewer' => [['generations' => 1]],
    'reasoning tokens differ' => [['reasoning_tokens' => 6369]],
    'image tokens differ' => [['input_image_tokens' => 765]],
]);

it('flags a day Pixelforge did not report', function () {
    $usage = usagePayload('2026-11-04', '2026-11-04', ['2026-11-04' => matchingDay()]);
    $result = app(UsageReconciliation::class)->compare(
        CarbonImmutable::parse('2026-11-03', 'UTC'),
        CarbonImmutable::parse('2026-11-04', 'UTC'),
        UsageReport::fromArray($usage),
    );

    expect($result['days'][1]['pixelforge'])->toBeNull()
        ->and($result['days'][1]['matches'])->toBeFalse()
        ->and($result['mismatched_days'])->toBe(1);
});
