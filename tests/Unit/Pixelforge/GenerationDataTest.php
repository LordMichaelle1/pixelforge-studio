<?php

use App\Enums\GenerationStatus;
use App\Pixelforge\Data\GenerationData;
use App\Pixelforge\InvalidProviderResponse;

it('parses the docs succeeded example', function () {
    $data = GenerationData::fromArray(succeededPayload(['metadata' => ['generation_id' => 'abc', 'other' => 'x']]));

    expect($data->id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
        ->and($data->status)->toBe(GenerationStatus::Succeeded)
        ->and($data->usage?->reasoning)->toBe(3184)
        ->and($data->rates->outputNano)->toBe(40_000)
        ->and($data->completedAt?->toIso8601ZuluString())->toBe('2026-11-04T14:03:29Z')
        ->and($data->localUuid())->toBe('abc');
});

it('reads a failed generation error', function () {
    $data = GenerationData::fromArray(failedPayload());

    expect($data->errorCode)->toBe('generation_failed')
        ->and($data->errorMessage)->toContain('could not produce');
});

it('converts timestamps to UTC', function () {
    $data = GenerationData::fromArray(succeededPayload(['completed_at' => '2026-11-05T00:30:00+01:00']));

    expect($data->completedAt?->toDateString())->toBe('2026-11-04');
});

it('rejects snapshots that would be unsafe to bill from', function (array $payload) {
    expect(fn () => GenerationData::fromArray($payload))->toThrow(InvalidProviderResponse::class);
})->with([
    'succeeded without usage' => [succeededPayload(['usage' => null])],
    'succeeded without completion' => [succeededPayload(['completed_at' => null])],
    'failed without an error' => [failedPayload(['error' => null])],
    'our own pending status' => [generationPayload(['status' => 'pending'])],
    'unknown status' => [generationPayload(['status' => 'done'])],
    'missing id' => [generationPayload(['id' => null])],
    'not a gen_ id' => [generationPayload(['id' => 'evt_123'])],
    'float rate' => [generationPayload(['rates' => ['input_text_tokens' => 5.0, 'input_image_tokens' => '10.00', 'output_tokens' => '40.00', 'reasoning_tokens' => '12.50']])],
    'string token count' => [succeededPayload(['usage' => ['input_text_tokens' => '12', 'input_image_tokens' => 765, 'output_tokens' => 6450, 'reasoning_tokens' => 3184]])],
    'garbage timestamp' => [generationPayload(['created_at' => 'yesterday-ish'])],
    'metadata not an object' => [generationPayload(['metadata' => 'x'])],
]);
