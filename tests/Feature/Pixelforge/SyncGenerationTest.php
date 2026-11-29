<?php

use App\Enums\GenerationStatus;
use App\Enums\LedgerEntryType;
use App\Jobs\SyncGeneration;
use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Pixelforge\PixelforgeApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

const GET_URL = 'pixelforge.test/v1/generations/gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K';

beforeEach(fn () => fakePricing());

function processingGeneration(): Generation
{
    $generation = withQueueFaked(fn () => createGeneration(fundedUser('1.00')));
    $generation->forceFill([
        'status' => GenerationStatus::Processing,
        'provider_id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
        'rates' => generationPayload()['rates'],
        'last_synced_at' => now()->subMinutes(5),
    ])->save();

    return $generation;
}

function runSync(Generation $generation): SyncGeneration
{
    $job = (new SyncGeneration($generation))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    return $job;
}

it('settles a success it finds by polling, exactly as a webhook would', function () {
    Http::fake([GET_URL => Http::response(succeededPayload())]);
    $polled = processingGeneration();

    runSync($polled);

    $polled->refresh();
    expect($polled->status)->toBe(GenerationStatus::Succeeded)
        ->and($polled->provider_cost_nano)->toBe(305_510_000)
        ->and($polled->charge_nano)->toBe(381_887_500)
        ->and($polled->billed_on?->toDateString())->toBe('2026-11-04')
        ->and(balanceOf($polled->user))->toBe('0.618112500');
});

it('returns the hold when polling finds a failure', function () {
    Http::fake([GET_URL => Http::response(failedPayload())]);
    $generation = processingGeneration();

    runSync($generation);

    expect($generation->refresh()->status)->toBe(GenerationStatus::Failed)
        ->and(balanceOf($generation->user))->toBe('1.000000000');
});

it('records that it checked when nothing has changed', function () {
    Http::fake([GET_URL => Http::response(generationPayload(['status' => 'processing']))]);
    $generation = processingGeneration();

    runSync($generation);

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Processing)
        ->and($generation->last_synced_at?->greaterThan(now()->subSeconds(5)))->toBeTrue();
});

it('charges once when a webhook already settled it', function () {
    Http::fake([GET_URL => Http::response(succeededPayload())]);
    $generation = processingGeneration();
    deliverWebhook($this, 'evt_1', 'generation.succeeded', succeededPayload());

    runSync($generation->refresh());

    expect(LedgerEntry::query()->where('type', LedgerEntryType::Charge)->count())->toBe(1)
        ->and(balanceOf($generation->user))->toBe('0.618112500');
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'gen_01JC'));
});

it('does not poll what it cannot or need not', function (array $state) {
    Http::fake();
    $generation = processingGeneration();
    $generation->forceFill($state)->save();

    runSync($generation);

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/generations'));
})->with([
    'not accepted yet' => [['status' => 'pending', 'provider_id' => null]],
    'already failed' => [['status' => 'failed', 'failure_code' => 'generation_failed']],
]);

it('waits as long as Pixelforge asks when rate limited', function () {
    Http::fake([GET_URL => Http::response(errorPayload('rate_limit_exceeded'), 429, ['Retry-After' => '9'])]);

    runSync(processingGeneration())->assertReleased(9);
});

it('raises the alarm and backs off when Pixelforge no longer knows the generation', function () {
    Http::fake([GET_URL => Http::response(errorPayload('not_found'), 404)]);
    Log::spy();
    $generation = processingGeneration();

    runSync($generation)->assertNotReleased();

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Processing)
        ->and($generation->last_synced_at?->greaterThan(now()->subSeconds(5)))->toBeTrue()
        ->and(balanceOf($generation->user))->toBe('0.532656250');
    Log::shouldHaveReceived('critical')->once();
});

it('lets the queue retry server and network errors', function (Closure $response, string $exception) {
    Http::fake([GET_URL => $response]);
    $generation = processingGeneration();

    expect(fn () => runSync($generation))->toThrow($exception)
        ->and($generation->refresh()->status)->toBe(GenerationStatus::Processing);
})->with([
    'server error' => [fn () => Http::response([], 500), PixelforgeApiException::class],
    'timeout' => [fn () => Http::failedConnection(), ConnectionException::class],
]);

it('runs on the provider queue under the shared Pixelforge rate limit', function () {
    $job = new SyncGeneration(processingGeneration());

    expect($job->queue)->toBe('provider')
        ->and($job->middleware()[0])->toBeInstanceOf(RateLimited::class);
});
