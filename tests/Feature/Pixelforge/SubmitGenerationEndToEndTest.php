<?php

use App\Enums\GenerationStatus;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

// No Queue::fake here: the sync queue runs SubmitGeneration for real once CreateGeneration commits.
it('submits a new generation through the real queue', function () {
    fakePricing();
    Http::fake(['pixelforge.test/v1/generations' => Http::response(generationPayload([
        'metadata' => ['generation_id' => '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10'],
    ]), 202)]);

    $generation = createGeneration(fundedUser('1.00'), ['uuid' => '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10']);

    expect($generation->refresh()->status)->toBe(GenerationStatus::Queued)
        ->and($generation->provider_id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K');
    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->header('Idempotency-Key') === ['6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10']);
});
