<?php

use App\Pixelforge\PricingRepository;
use App\Pixelforge\PricingUnavailable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

const PRICING_URL = 'pixelforge.test/v1/pricing';

it('fetches pricing once and serves it from cache for five minutes', function () {
    Http::fake([PRICING_URL => Http::response(pricingPayload())]);
    $repository = app(PricingRepository::class);

    $first = $repository->current();
    $second = $repository->current();

    expect($first->rates->outputNano)->toBe(40_000)
        ->and($second->toArray())->toBe($first->toArray());
    Http::assertSentCount(1);

    $this->travel(301)->seconds();
    $repository->current();

    Http::assertSentCount(2);
});

it('keeps quoting the last known pricing while the provider is down', function () {
    Http::fake([PRICING_URL => Http::sequence()
        ->push(pricingPayload())
        ->push(['error' => ['code' => 'overloaded']], 503)
        ->push(pricingPayload())]);
    Log::spy();
    $repository = app(PricingRepository::class);

    $repository->current();
    $this->travel(301)->seconds();

    expect($repository->current()->rates->reasoningNano)->toBe(12_500);
    Log::shouldHaveReceived('warning')->once();

    // It backs off for 30 seconds instead of retrying on every estimate.
    $repository->current();
    Http::assertSentCount(2);

    $this->travel(31)->seconds();
    $repository->current();
    Http::assertSentCount(3);
});

it('fails loudly when it has never seen pricing', function (Closure $response) {
    Http::fake([PRICING_URL => $response]);

    app(PricingRepository::class)->current();
})->throws(PricingUnavailable::class)->with([
    'server error' => [fn () => Http::response('', 500)],
    'connection error' => [fn () => Http::failedConnection()],
    'malformed body' => [fn () => Http::response(['rates' => ['output_tokens' => '40.0001']])],
]);

it('never caches a malformed response', function () {
    $malformed = pricingPayload();
    $malformed['rates']['output_tokens'] = '40.0001';
    Http::fake([PRICING_URL => Http::response($malformed)]);

    rescue(fn () => app(PricingRepository::class)->current(), report: false);

    expect(Cache::get(PricingRepository::CURRENT_KEY))->toBeNull()
        ->and(Cache::get(PricingRepository::LAST_GOOD_KEY))->toBeNull();
});
