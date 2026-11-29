<?php

use App\Billing\IdempotencyKeyReused;
use App\Billing\InsufficientCredits;
use App\Enums\GenerationStatus;
use App\Enums\LedgerEntryType;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Pixelforge\PricingUnavailable;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    fakePricing();
});

it('saves a pending generation and holds the estimate maximum', function () {
    $user = fundedUser('1.00');

    $generation = createGeneration($user);

    expect($generation->status)->toBe(GenerationStatus::Pending)
        ->and($generation->markup_bps)->toBe(2500)
        ->and($generation->estimated_charge_min_nano)->toBe(357_781_250)
        ->and($generation->estimated_charge_max_nano)->toBe(467_343_750)
        ->and($generation->hold_nano)->toBe(467_343_750)
        ->and($generation->rates)->toBeNull()
        ->and($generation->charge_nano)->toBeNull()
        ->and(balanceOf($user))->toBe('0.532656250');

    $hold = LedgerEntry::query()->where('generation_id', $generation->id)->sole();
    expect($hold->type)->toBe(LedgerEntryType::Hold)
        ->and($hold->amount_nano)->toBe(-467_343_750);
});

it('refuses a generation the balance cannot cover and saves nothing', function () {
    // One nanodollar short of the maximum.
    $user = fundedUser('0.467343749');

    expect(fn () => createGeneration($user))->toThrow(function (InsufficientCredits $e) {
        expect($e->required->toDecimalString())->toBe('0.467343750')
            ->and($e->available->toDecimalString())->toBe('0.467343749');
    });

    expect(Generation::count())->toBe(0)
        ->and(LedgerEntry::query()->where('type', LedgerEntryType::Hold)->count())->toBe(0)
        ->and(balanceOf($user))->toBe('0.467343749');
});

it('accepts a balance that exactly covers the maximum', function () {
    $user = fundedUser('0.467343750');

    createGeneration($user);

    expect(balanceOf($user))->toBe('0.000000000');
});

it('refuses a new user, who starts with no credit', function () {
    expect(fn () => createGeneration(User::factory()->create()))->toThrow(InsufficientCredits::class);
});

it('counts earlier holds against the balance', function () {
    $user = fundedUser('0.90');

    createGeneration($user);

    expect(fn () => createGeneration($user))->toThrow(InsufficientCredits::class)
        ->and(Generation::count())->toBe(1)
        ->and(balanceOf($user))->toBe('0.432656250');
});

it('returns the first generation when the same form is submitted twice', function () {
    $user = fundedUser('1.00');
    $uuid = '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10';

    $first = createGeneration($user, ['uuid' => $uuid]);
    $second = createGeneration($user, ['uuid' => $uuid]);

    expect($second->id)->toBe($first->id)
        ->and(Generation::count())->toBe(1)
        ->and(LedgerEntry::query()->where('type', LedgerEntryType::Hold)->count())->toBe(1)
        ->and(balanceOf($user))->toBe('0.532656250');
});

it('rejects a submission token reused for something else', function (Closure $reuse) {
    $owner = fundedUser('1.00');
    $uuid = '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10';
    createGeneration($owner, ['uuid' => $uuid]);

    expect(fn () => $reuse($owner, $uuid))->toThrow(IdempotencyKeyReused::class)
        ->and(Generation::count())->toBe(1)
        ->and(balanceOf($owner))->toBe('0.532656250');
})->with([
    'another user' => fn (User $owner, string $uuid) => createGeneration(fundedUser('1.00'), ['uuid' => $uuid]),
    'another prompt' => fn (User $owner, string $uuid) => createGeneration($owner, ['uuid' => $uuid, 'prompt' => 'a red fox']),
    'other references' => fn (User $owner, string $uuid) => createGeneration($owner, ['uuid' => $uuid, 'referenceImages' => []]),
]);

it('rejects a submission token that is not a UUID', function () {
    expect(fn () => createGeneration(fundedUser('1.00'), ['uuid' => 'not-a-uuid']))->toThrow(InvalidArgumentException::class)
        ->and(Generation::count())->toBe(0);
});

it('saves nothing when pricing is unavailable', function () {
    // A fresh fake: the stub registered in beforeEach would otherwise answer first.
    Http::swap(new HttpFactory);
    Http::preventStrayRequests();
    Http::fake(['pixelforge.test/v1/pricing' => Http::response(status: 503)]);
    $user = fundedUser('1.00');

    expect(fn () => createGeneration($user))->toThrow(PricingUnavailable::class)
        ->and(Generation::count())->toBe(0)
        ->and(balanceOf($user))->toBe('1.000000000');
});

it('stores the markup in force when it was submitted', function () {
    config(['pixelforge.markup_bps' => 5000]);

    $generation = createGeneration(fundedUser('1.00'));

    // 0.373875000 provider maximum at +50%.
    expect($generation->markup_bps)->toBe(5000)
        ->and($generation->hold_nano)->toBe(560_812_500);
});

it('queues the submission once, after the generation and its hold are saved', function () {
    $user = fundedUser('1.00');
    $uuid = '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10';

    $generation = createGeneration($user, ['uuid' => $uuid]);
    createGeneration($user, ['uuid' => $uuid]);

    Queue::assertPushedOn('provider', SubmitGeneration::class, fn (SubmitGeneration $job) => $job->generation->is($generation));
    Queue::assertPushed(SubmitGeneration::class, 1);
});

it('queues nothing when the generation is refused', function () {
    expect(fn () => createGeneration(fundedUser('0.10')))->toThrow(InsufficientCredits::class);

    Queue::assertNothingPushed();
});
