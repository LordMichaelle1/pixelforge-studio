<?php

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Models\Generation;
use App\Pixelforge\ErrorCode;
use App\Pixelforge\InvalidProviderResponse;
use App\Pixelforge\PixelforgeApiException;
use App\Pixelforge\PixelforgeClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    fakePricing();
});

function pendingGeneration(array $overrides = []): Generation
{
    return createGeneration(fundedUser('1.00'), $overrides);
}

it('submits only the stored request, keyed by our uuid', function () {
    Http::fake(['pixelforge.test/v1/generations' => Http::response(generationPayload(), 202)]);
    $generation = pendingGeneration(['uuid' => '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10']);

    $created = app(PixelforgeClient::class)->createGeneration($generation);

    expect($created->replayed)->toBeFalse()
        ->and($created->generation->id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K');
    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === 'https://pixelforge.test/v1/generations'
        && $request->header('Idempotency-Key') === ['6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10']
        && $request->header('Authorization') === ['Bearer pf_test_key']
        && $request->data() === [
            'prompt' => str_repeat('a', 400),
            'size' => '1536x1024',
            'quality' => 'high',
            'metadata' => ['generation_id' => '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10'],
            'reference_images' => ['https://example.com/a.png', 'https://example.com/b.png'],
        ]);
});

it('leaves out reference_images when there are none', function () {
    Http::fake(['pixelforge.test/v1/generations' => Http::response(generationPayload(), 202)]);

    app(PixelforgeClient::class)->createGeneration(pendingGeneration([
        'referenceImages' => [], 'size' => ImageSize::Square, 'quality' => ImageQuality::Low,
    ]));

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && ! array_key_exists('reference_images', $request->data()));
});

it('notices an idempotent replay', function () {
    Http::fake(['pixelforge.test/v1/generations' => Http::response(generationPayload(['status' => 'processing']), 202, ['Idempotent-Replayed' => 'true'])]);

    $created = app(PixelforgeClient::class)->createGeneration(pendingGeneration());

    expect($created->replayed)->toBeTrue();
});

it('retrieves a generation by its provider id', function () {
    Http::fake(['pixelforge.test/v1/generations/gen_abc' => Http::response(succeededPayload(['id' => 'gen_abc']))]);

    expect(app(PixelforgeClient::class)->getGeneration('gen_abc')->usage?->output)->toBe(6450);
});

it('turns error responses into typed exceptions', function (int $status, array $body, array $headers, ErrorCode $code, ?int $retryAfter, bool $createdNothing) {
    Http::fake(['pixelforge.test/v1/generations' => Http::response($body, $status, $headers)]);

    expect(fn () => app(PixelforgeClient::class)->createGeneration(pendingGeneration()))
        ->toThrow(function (PixelforgeApiException $e) use ($status, $code, $retryAfter, $createdNothing) {
            expect($e->errorCode)->toBe($code)
                ->and($e->status)->toBe($status)
                ->and($e->retryAfter)->toBe($retryAfter)
                ->and($e->createdNothing())->toBe($createdNothing);
        });
})->with([
    'rate limited' => [429, errorPayload('rate_limit_exceeded'), ['Retry-After' => '12'], ErrorCode::RateLimitExceeded, 12, true],
    'too many running' => [429, errorPayload('concurrency_limit_exceeded'), ['Retry-After' => '5'], ErrorCode::ConcurrencyLimitExceeded, 5, true],
    'overloaded' => [503, errorPayload('overloaded'), ['Retry-After' => '2'], ErrorCode::Overloaded, 2, true],
    'blocked prompt' => [400, errorPayload('content_policy_violation'), [], ErrorCode::ContentPolicyViolation, null, true],
    'bad key' => [401, errorPayload('invalid_api_key'), [], ErrorCode::InvalidApiKey, null, true],
    'unknown code' => [418, errorPayload('teapot'), [], ErrorCode::Unknown, null, true],
    'plain 500' => [500, [], [], ErrorCode::Unknown, null, false],
    'bad gateway html' => [502, ['<html>'], [], ErrorCode::Unknown, null, false],
]);

it('keeps the provider error message', function () {
    Http::fake(['pixelforge.test/v1/generations' => Http::response(errorPayload('content_policy_violation', 'The prompt was rejected.'), 400)]);

    expect(fn () => app(PixelforgeClient::class)->createGeneration(pendingGeneration()))
        ->toThrow(PixelforgeApiException::class, 'The prompt was rejected.');
});

it('rejects a 2xx body that is not a generation', function () {
    Http::fake(['pixelforge.test/v1/generations' => Http::response(['ok' => true], 202)]);

    expect(fn () => app(PixelforgeClient::class)->createGeneration(pendingGeneration()))->toThrow(InvalidProviderResponse::class);
});
