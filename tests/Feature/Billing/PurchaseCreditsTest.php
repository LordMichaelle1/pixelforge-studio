<?php

use App\Actions\PurchaseCredits;
use App\Billing\IdempotencyKeyReused;
use App\Enums\CreditPack;
use App\Enums\LedgerEntryType;
use App\Models\LedgerEntry;
use App\Models\User;

it('adds the pack to the balance as a purchase entry', function (CreditPack $pack, string $balance) {
    $user = User::factory()->create();

    $entry = app(PurchaseCredits::class)->handle($user, $pack, '0b6f2c1e-8a4d-4f3b-9e7a-1c2d3e4f5a6b');

    expect($entry->type)->toBe(LedgerEntryType::Purchase)
        ->and($entry->generation_id)->toBeNull()
        ->and(balanceOf($user))->toBe($balance);
})->with([
    [CreditPack::Five, '5.000000000'],
    [CreditPack::Ten, '10.000000000'],
    [CreditPack::TwentyFive, '25.000000000'],
]);

it('buys once when the same form is submitted twice', function () {
    $user = User::factory()->create();
    $token = '0b6f2c1e-8a4d-4f3b-9e7a-1c2d3e4f5a6b';

    $first = app(PurchaseCredits::class)->handle($user, CreditPack::Ten, $token);
    $second = app(PurchaseCredits::class)->handle($user, CreditPack::Ten, $token);

    expect($second->id)->toBe($first->id)
        ->and(LedgerEntry::count())->toBe(1)
        ->and(balanceOf($user))->toBe('10.000000000');
});

it('rejects a purchase token reused for something else', function (Closure $reuse) {
    $owner = User::factory()->create();
    $token = '0b6f2c1e-8a4d-4f3b-9e7a-1c2d3e4f5a6b';
    app(PurchaseCredits::class)->handle($owner, CreditPack::Five, $token);

    expect(fn () => $reuse($owner, $token))->toThrow(IdempotencyKeyReused::class)
        ->and(LedgerEntry::count())->toBe(1)
        ->and(balanceOf($owner))->toBe('5.000000000');
})->with([
    'another amount' => fn (User $owner, string $token) => app(PurchaseCredits::class)->handle($owner, CreditPack::TwentyFive, $token),
    'another user' => fn (User $owner, string $token) => app(PurchaseCredits::class)->handle(User::factory()->create(), CreditPack::Five, $token),
]);

it('rejects a purchase token that is not a UUID', function () {
    expect(fn () => app(PurchaseCredits::class)->handle(User::factory()->create(), CreditPack::Five, 'twice'))
        ->toThrow(InvalidArgumentException::class)
        ->and(LedgerEntry::count())->toBe(0);
});
