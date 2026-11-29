<?php

use App\Actions\PurchaseCredits;
use App\Billing\InsufficientCredits;
use App\Enums\CreditPack;
use App\Enums\LedgerEntryType;
use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Pixelforge\PricingRepository;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Needs the pcntl extension.');
    }

    Queue::fake();
    fakePricing();
    // Warm the pricing cache so every worker estimates without a request.
    app(PricingRepository::class)->current();
});

it('lets only as many simultaneous submissions through as the balance covers', function () {
    // Room for two worst-case holds of 0.467343750, not three.
    $user = fundedUser('1.00');

    $results = race(6, fn (int $i): string => createGeneration($user)->uuid !== '' ? 'created' : 'none');

    $outcomes = array_count_values($results);
    ksort($outcomes);

    expect($outcomes)->toBe([InsufficientCredits::class => 4, 'created' => 2])
        ->and(Generation::count())->toBe(2)
        ->and(LedgerEntry::query()->where('type', LedgerEntryType::Hold)->count())->toBe(2)
        ->and(balanceOf($user))->toBe('0.065312500');
    $this->artisan('ledger:verify')->assertSuccessful();
});

it('creates one generation and one hold when the same form lands several times at once', function () {
    $user = fundedUser('5.00');
    $uuid = '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10';

    $results = race(5, fn (int $i): string => (string) createGeneration($user, ['uuid' => $uuid])->id);

    expect(array_unique($results))->toHaveCount(1)
        ->and(Generation::count())->toBe(1)
        ->and(LedgerEntry::query()->where('type', LedgerEntryType::Hold)->count())->toBe(1)
        ->and(balanceOf($user))->toBe('4.532656250');
});

it('applies simultaneous purchases with the same token once', function () {
    $user = User::factory()->create();
    $token = '0b6f2c1e-8a4d-4f3b-9e7a-1c2d3e4f5a6b';

    $results = race(5, fn (int $i): string => (string) app(PurchaseCredits::class)
        ->handle($user, CreditPack::Ten, $token)->id);

    expect(array_unique($results))->toHaveCount(1)
        ->and(LedgerEntry::count())->toBe(1)
        ->and(balanceOf($user))->toBe('10.000000000');
});
