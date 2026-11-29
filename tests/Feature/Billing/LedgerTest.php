<?php

use App\Billing\Ledger;
use App\Enums\LedgerEntryType;
use App\Models\LedgerEntry;
use App\Money\Usd;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    fakePricing();
});

function ledger(): Ledger
{
    return app(Ledger::class);
}

/**
 * @return array<string, int>
 */
function entriesFor(int $generationId): array
{
    return LedgerEntry::query()->where('generation_id', $generationId)->orderBy('id')->get()
        ->mapWithKeys(fn (LedgerEntry $entry) => [$entry->type->value => $entry->amount_nano])
        ->all();
}

it('settles a success: the hold comes back and only the actual charge is taken', function () {
    $user = fundedUser('1.00');
    $generation = createGeneration($user);

    // The docs usage sample, 0.169080000, at +25%.
    ledger()->settle($generation, Usd::fromDecimalString('0.211350000'));

    expect(entriesFor($generation->id))->toBe([
        'hold' => -467_343_750,
        'release' => 467_343_750,
        'charge' => -211_350_000,
    ])->and(balanceOf($user))->toBe('0.788650000');
});

it('releases a failure in full, so failed generations are free', function () {
    $user = fundedUser('1.00');
    $generation = createGeneration($user);

    ledger()->release($generation);

    expect(entriesFor($generation->id))->toBe(['hold' => -467_343_750, 'release' => 467_343_750])
        ->and(balanceOf($user))->toBe('1.000000000');
});

it('never settles or releases a generation twice', function (Closure $first, Closure $second) {
    $user = fundedUser('1.00');
    $generation = createGeneration($user);
    $first($generation);
    $balance = balanceOf($user);

    expect(fn () => $second($generation))->toThrow(UniqueConstraintViolationException::class)
        ->and(balanceOf($user))->toBe($balance);
})->with([
    'settle twice' => [
        fn ($g) => ledger()->settle($g, Usd::fromDecimalString('0.2')),
        fn ($g) => ledger()->settle($g, Usd::fromDecimalString('0.2')),
    ],
    'release twice' => [
        fn ($g) => ledger()->release($g),
        fn ($g) => ledger()->release($g),
    ],
    'settle after release' => [
        fn ($g) => ledger()->release($g),
        fn ($g) => ledger()->settle($g, Usd::fromDecimalString('0.2')),
    ],
    'release after settle' => [
        fn ($g) => ledger()->settle($g, Usd::fromDecimalString('0.2')),
        fn ($g) => ledger()->release($g),
    ],
]);

it('records a charge above the hold instead of losing it, and raises the alarm', function () {
    Log::spy();
    $user = fundedUser('0.50');
    $generation = createGeneration($user);

    ledger()->settle($generation, Usd::fromDecimalString('0.600000000'));

    expect(balanceOf($user))->toBe('-0.100000000');
    Log::shouldHaveReceived('critical')->once();
});

it('refuses to release a generation that was never held', function () {
    $user = fundedUser('1.00');
    $generation = createGeneration($user);
    // Simulate a generation saved without its hold (only possible by bypassing CreateGeneration).
    DB::unprepared('ALTER TABLE ledger_entries DISABLE TRIGGER ledger_entries_append_only');
    DB::table('ledger_entries')->where('generation_id', $generation->id)->delete();
    DB::unprepared('ALTER TABLE ledger_entries ENABLE TRIGGER ledger_entries_append_only');

    expect(fn () => ledger()->release($generation))->toThrow(LogicException::class)
        ->and(LedgerEntry::query()->where('type', LedgerEntryType::Release)->count())->toBe(0);
});

it('rejects a negative charge or a non-positive purchase', function () {
    $user = fundedUser('1.00');
    $generation = createGeneration($user);

    expect(fn () => ledger()->settle($generation, Usd::nano(-1)))->toThrow(InvalidArgumentException::class)
        ->and(fn () => ledger()->purchase($user, Usd::zero(), (string) Str::uuid()))->toThrow(InvalidArgumentException::class)
        ->and(balanceOf($user))->toBe('0.532656250');
});

it('keeps ledger entries append-only, in PHP and in the database', function () {
    fundedUser('1.00');
    $entry = LedgerEntry::query()->sole();

    expect(fn () => $entry->update(['amount_nano' => 1]))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class)
        // Each in its own savepoint: a failed statement aborts the surrounding Postgres transaction.
        ->and(fn () => DB::transaction(fn () => DB::table('ledger_entries')->update(['amount_nano' => 1])))->toThrow(QueryException::class, 'append-only')
        ->and(fn () => DB::transaction(fn () => DB::table('ledger_entries')->delete()))->toThrow(QueryException::class, 'append-only')
        ->and(LedgerEntry::query()->sole()->amount_nano)->toBe(1_000_000_000);
});

it('rejects entries whose sign or shape does not fit their type', function (array $row) {
    $user = fundedUser('1.00');
    $generation = createGeneration($user);

    $insert = fn () => DB::table('ledger_entries')->insert(array_merge([
        'user_id' => $user->id,
        'generation_id' => $generation->id,
        'idempotency_key' => null,
        'created_at' => now(),
    ], $row));

    expect($insert)->toThrow(QueryException::class, 'check constraint');
})->with([
    'positive charge' => [['type' => 'charge', 'amount_nano' => 5]],
    'negative release' => [['type' => 'release', 'amount_nano' => -5]],
    'purchase tied to a generation' => [['type' => 'purchase', 'amount_nano' => 5, 'idempotency_key' => '0b6f2c1e-8a4d-4f3b-9e7a-1c2d3e4f5a6b']],
    'unknown type' => [['type' => 'refund', 'amount_nano' => 5]],
]);

it('rejects a generation marked succeeded without its charge', function () {
    $generation = createGeneration(fundedUser('1.00'));

    expect(fn () => DB::table('generations')->where('id', $generation->id)->update(['status' => 'succeeded']))
        ->toThrow(QueryException::class, 'generations_charged_iff_succeeded');
});

it('verifies that every balance equals the sum of its entries', function () {
    $user = fundedUser('2.00');
    ledger()->settle(createGeneration($user), Usd::fromDecimalString('0.211350000'));
    ledger()->release(createGeneration($user));
    createGeneration($user);

    expect(ledger()->drift())->toBeEmpty();
    $this->artisan('ledger:verify')->assertSuccessful();

    DB::table('users')->where('id', $user->id)->increment('balance_nano', 1);

    expect(ledger()->drift()->sole()->id)->toBe($user->id);
    $this->artisan('ledger:verify')->assertFailed();
});
