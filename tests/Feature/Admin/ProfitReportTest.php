<?php

use App\Actions\FailGeneration;
use App\Models\LedgerEntry;
use App\Reports\ProfitReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    fakePricing();
});

function profitReport(string $from, string $to, ?int $userId = null): array
{
    return app(ProfitReport::class)->build(CarbonImmutable::parse($from, 'UTC'), CarbonImmutable::parse($to, 'UTC'), $userId);
}

it('sums what users paid, what Pixelforge charged and the profit, per day and user', function () {
    $alice = fundedUser('5.00');
    $bob = fundedUser('5.00');
    succeedAt(createGeneration($alice), '2026-11-04T10:00:00Z');
    succeedAt(createGeneration($alice), '2026-11-04T11:00:00Z');
    succeedAt(createGeneration($bob), '2026-11-04T12:00:00Z');

    $report = profitReport('2026-11-04', '2026-11-04');
    $day = $report['days'][0];

    expect($day['date'])->toBe('2026-11-04')
        ->and($day['rows'])->toHaveCount(2)
        ->and($day['total'])->toBe([
            'generations' => 3,
            'charge_nano' => '1145662500',   // 3 x 0.381887500
            'provider_cost_nano' => '916530000', // 3 x 0.305510000
            'profit_nano' => '229132500',
        ])
        ->and($report['total'])->toBe($day['total']);

    $aliceRow = collect($day['rows'])->firstWhere('user_id', $alice->id);
    expect($aliceRow['generations'])->toBe(2)
        ->and($aliceRow['charge_nano'])->toBe('763775000')
        ->and($aliceRow['profit_nano'])->toBe('152755000');
});

it('counts a generation on the UTC day Pixelforge completed it, like GET /v1/usage', function () {
    $user = fundedUser('5.00');
    // Submitted on the 4th, finished just after midnight UTC.
    succeedAt(createGeneration($user), '2026-11-05T00:00:30Z');

    $report = profitReport('2026-11-04', '2026-11-05');

    expect($report['days'][0]['date'])->toBe('2026-11-05')
        ->and($report['days'][0]['total']['generations'])->toBe(1)
        ->and($report['days'][1]['total']['generations'])->toBe(0);
});

it('leaves out failed and unfinished generations, which cost nothing', function () {
    $user = fundedUser('5.00');
    createGeneration($user);
    app(FailGeneration::class)->handle(createGeneration($user), 'generation_failed', 'x');
    succeedAt(createGeneration($user), '2026-11-04T10:00:00Z');

    expect(profitReport('2026-11-01', '2026-11-30')['total']['generations'])->toBe(1);
});

it('lists every day in the range, newest first, including empty ones', function () {
    $report = profitReport('2026-11-01', '2026-11-03');

    expect(array_column($report['days'], 'date'))->toBe(['2026-11-03', '2026-11-02', '2026-11-01'])
        ->and($report['days'][0]['rows'])->toBe([])
        ->and($report['total']['charge_nano'])->toBe('0');
});

it('filters to one user in the query', function () {
    $alice = fundedUser('5.00');
    $bob = fundedUser('5.00');
    succeedAt(createGeneration($alice), '2026-11-04T10:00:00Z');
    succeedAt(createGeneration($bob), '2026-11-04T10:00:00Z');

    $report = profitReport('2026-11-04', '2026-11-04', $bob->id);

    expect($report['days'][0]['rows'])->toHaveCount(1)
        ->and($report['days'][0]['rows'][0]['email'])->toBe($bob->email)
        ->and($report['total']['generations'])->toBe(1);
});

it('agrees with the ledger: report spend equals the sum of charge entries', function () {
    $user = fundedUser('5.00');
    succeedAt(createGeneration($user), '2026-11-04T10:00:00Z');
    succeedAt(createGeneration($user), '2026-11-05T10:00:00Z');

    $ledgerCharges = -LedgerEntry::query()->where('type', 'charge')->sum('amount_nano');

    expect(profitReport('2026-11-01', '2026-11-30')['total']['charge_nano'])->toBe((string) $ledgerCharges);
});
