<?php

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Pixelforge\PixelforgeApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

const CREATE_URL = 'pixelforge.test/v1/generations';
const UUID = '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10';

beforeEach(function () {
    Queue::fake();
    fakePricing();
});

function pending(): Generation
{
    return createGeneration(fundedUser('1.00'), ['uuid' => UUID]);
}

/**
 * Runs the job once, as a worker would, and returns it so releases can be asserted.
 */
function runSubmit(Generation $generation): SubmitGeneration
{
    $job = (new SubmitGeneration($generation))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    return $job;
}

function accepted(array $overrides = []): array
{
    return generationPayload(['metadata' => ['generation_id' => UUID], ...$overrides]);
}

it('marks the generation queued once Pixelforge accepts it', function () {
    Http::fake([CREATE_URL => Http::response(accepted(), 202)]);
    $generation = pending();

    runSubmit($generation)->assertNotReleased();

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Queued)
        ->and($generation->provider_id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
        ->and($generation->submit_attempts)->toBe(1)
        ->and(balanceOf($generation->user))->toBe('0.532656250');
});

it('settles straight away when a replay reports it already succeeded', function () {
    Http::fake([CREATE_URL => Http::response(succeededPayload(['metadata' => ['generation_id' => UUID]]), 202, ['Idempotent-Replayed' => 'true'])]);
    $generation = pending();

    runSubmit($generation);

    expect($generation->refresh()->charge_nano)->toBe(381_887_500)
        ->and(balanceOf($generation->user))->toBe('0.618112500');
});

it('waits as long as Pixelforge asks when rate limited', function (string $code, array $headers, int $delay) {
    Http::fake([CREATE_URL => Http::response(errorPayload($code), 429, $headers)]);
    $generation = pending();

    runSubmit($generation)->assertReleased($delay);

    expect($generation->refresh()->status)->toBe(GenerationStatus::Pending)
        ->and(balanceOf($generation->user))->toBe('0.532656250');
})->with([
    'requests per minute' => ['rate_limit_exceeded', ['Retry-After' => '12'], 12],
    'too many running' => ['concurrency_limit_exceeded', ['Retry-After' => '5'], 5],
    'no Retry-After header' => ['concurrency_limit_exceeded', [], 5],
]);

it('backs off further each time Pixelforge is overloaded', function () {
    Http::fake([CREATE_URL => Http::response(errorPayload('overloaded'), 503, ['Retry-After' => '2'])]);
    $generation = pending();

    foreach (SubmitGeneration::OVERLOADED_BACKOFF as $delay) {
        runSubmit($generation)->assertReleased($delay);
    }

    expect($generation->refresh()->status)->toBe(GenerationStatus::Pending);
});

it('gives up after six overloaded answers and gives the hold back', function () {
    Http::fake([CREATE_URL => Http::response(errorPayload('overloaded'), 503, ['Retry-After' => '2'])]);
    $generation = pending();

    foreach (range(1, 6) as $attempt) {
        $job = runSubmit($generation);
    }

    $job->assertNotReleased();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Failed)
        ->and($generation->failure_code)->toBe('provider_unavailable')
        ->and(balanceOf($generation->user))->toBe('1.000000000');
    Http::assertSentCount(7); // one pricing fetch plus six submissions
});

it('respects a Retry-After longer than its own backoff', function () {
    Http::fake([CREATE_URL => Http::response(errorPayload('overloaded'), 503, ['Retry-After' => '40'])]);

    runSubmit(pending())->assertReleased(40);
});

it('recovers when Pixelforge is overloaded and then accepts', function () {
    Http::fake([CREATE_URL => Http::sequence()
        ->push(errorPayload('overloaded'), 503, ['Retry-After' => '2'])
        ->push(accepted(), 202)]);
    $generation = pending();

    runSubmit($generation)->assertReleased(2);
    runSubmit($generation);

    expect($generation->refresh()->status)->toBe(GenerationStatus::Queued)
        ->and(Generation::count())->toBe(1);
});

it('fails right away, for free, when Pixelforge refuses the request', function (int $status, string $code, string $failure) {
    Http::fake([CREATE_URL => Http::response(errorPayload($code, 'Provider says no.'), $status)]);
    Log::spy();
    $generation = pending();

    runSubmit($generation)->assertNotReleased();

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->failure_code)->toBe($failure)
        ->and($generation->charge_nano)->toBeNull()
        ->and(balanceOf($generation->user))->toBe('1.000000000');
})->with([
    'blocked prompt' => [400, 'content_policy_violation', 'content_policy_violation'],
    'invalid parameters' => [422, 'validation_failed', 'validation_failed'],
    'daily quota used up' => [429, 'daily_limit_exceeded', 'daily_limit_reached'],
    'bad API key' => [401, 'invalid_api_key', 'configuration_error'],
    'key reused with other parameters' => [409, 'idempotency_key_reused', 'configuration_error'],
]);

it('shows the user the provider\'s reason for a blocked prompt', function () {
    Http::fake([CREATE_URL => Http::response(errorPayload('content_policy_violation', 'The prompt was rejected.'), 400)]);
    $generation = pending();

    runSubmit($generation);

    expect($generation->refresh()->failure_message)->toBe('The prompt was rejected.');
});

it('raises the alarm when our own setup is wrong', function () {
    Http::fake([CREATE_URL => Http::response(errorPayload('invalid_api_key'), 401)]);
    Log::spy();

    runSubmit(pending());

    Log::shouldHaveReceived('critical')->once();
});

it('never fails a generation on an ambiguous error, because Pixelforge may have created it', function (Closure $response, string $exception) {
    Http::fake([CREATE_URL => $response]);
    $generation = pending();

    expect(fn () => runSubmit($generation))->toThrow($exception);

    expect($generation->refresh()->status)->toBe(GenerationStatus::Pending)
        ->and(balanceOf($generation->user))->toBe('0.532656250');
})->with([
    'timeout' => [fn () => Http::failedConnection(), ConnectionException::class],
    'server error' => [fn () => Http::response([], 500), PixelforgeApiException::class],
    'bad gateway' => [fn () => Http::response('<html>', 502), PixelforgeApiException::class],
]);

it('retries with the same Idempotency-Key, so a lost response creates no duplicate', function () {
    Http::fake([CREATE_URL => Http::sequence()
        ->pushFailedConnection()
        ->push(accepted(), 202, ['Idempotent-Replayed' => 'true'])]);
    $generation = pending();

    expect(fn () => runSubmit($generation))->toThrow(ConnectionException::class);
    runSubmit($generation);

    $keys = Http::recorded(fn (Request $request) => $request->method() === 'POST')
        ->map(fn (array $pair) => $pair[0]->header('Idempotency-Key')[0])
        ->values();
    expect($keys->all())->toBe([UUID, UUID])
        ->and($generation->refresh()->status)->toBe(GenerationStatus::Queued)
        ->and($generation->submit_attempts)->toBe(2);
});

it('does nothing once the generation was accepted elsewhere', function (array $state) {
    $generation = pending();
    $generation->forceFill($state)->save();

    runSubmit($generation)->assertNotReleased();

    Http::assertNotSent(fn (Request $request) => $request->method() === 'POST');
})->with([
    'webhook already attached it' => [['status' => 'queued', 'provider_id' => 'gen_abc']],
    'provider id known, still pending' => [['provider_id' => 'gen_abc']],
]);

it('waits for a free slot instead of spending a request on a certain 429', function () {
    $user = fundedUser('5.00');
    foreach (range(1, 3) as $i) {
        createGeneration($user)->forceFill(['status' => $i === 1 ? 'processing' : 'queued', 'provider_id' => "gen_{$i}"])->save();
    }
    $generation = createGeneration($user);

    runSubmit($generation)->assertReleased(5);

    Http::assertNotSent(fn (Request $request) => $request->method() === 'POST');
    expect($generation->refresh()->submit_attempts)->toBe(0);
});

it('runs on the provider queue under the shared Pixelforge rate limit', function () {
    $job = new SubmitGeneration(pending());

    expect($job->queue)->toBe('provider')
        ->and($job->middleware()[0])->toBeInstanceOf(RateLimited::class)
        ->and($job->maxExceptions)->toBe(3)
        ->and(now()->diffInMinutes($job->retryUntil()))->toEqualWithDelta(15, 0.1);
});
