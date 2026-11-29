<?php

use App\Actions\ApplyProviderSnapshot;
use App\Actions\FailGeneration;
use App\Enums\GenerationStatus;
use App\Pixelforge\Data\GenerationData;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    fakePricing();
});

it('fails a generation Pixelforge never accepted and gives the hold back', function () {
    $generation = createGeneration(fundedUser('1.00'));

    expect(app(FailGeneration::class)->handle($generation, 'provider_unavailable', 'Try again later.'))->toBeTrue();

    expect($generation->refresh()->status)->toBe(GenerationStatus::Failed)
        ->and($generation->failure_code)->toBe('provider_unavailable')
        ->and(balanceOf($generation->user))->toBe('1.000000000');
});

it('leaves a generation alone once Pixelforge has accepted it', function () {
    // A webhook attached it while the submit job was handling a rejected retry.
    $generation = createGeneration(fundedUser('1.00'), ['uuid' => '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10']);
    app(ApplyProviderSnapshot::class)->handle(GenerationData::fromArray(generationPayload([
        'metadata' => ['generation_id' => '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10'],
    ])), 'webhook');

    expect(app(FailGeneration::class)->handle($generation, 'provider_unavailable', 'Try again later.'))->toBeFalse();

    expect($generation->refresh()->status)->toBe(GenerationStatus::Queued)
        ->and(balanceOf($generation->user))->toBe('0.532656250');
});

it('does nothing to a generation that already failed', function () {
    $generation = createGeneration(fundedUser('1.00'));
    app(FailGeneration::class)->handle($generation, 'provider_unavailable', 'Try again later.');

    expect(app(FailGeneration::class)->handle($generation, 'daily_limit_reached', 'Tomorrow.'))->toBeFalse()
        ->and($generation->refresh()->failure_code)->toBe('provider_unavailable')
        ->and(balanceOf($generation->user))->toBe('1.000000000');
});
