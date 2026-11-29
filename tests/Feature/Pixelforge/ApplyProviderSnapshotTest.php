<?php

use App\Actions\ApplyProviderSnapshot;
use App\Enums\GenerationStatus;
use App\Enums\LedgerEntryType;
use App\Enums\SnapshotOutcome;
use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Pixelforge\Data\GenerationData;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    fakePricing();
});

/**
 * @param  array<string, mixed>  $payload
 */
function applySnapshot(array $payload, string $source = 'webhook'): SnapshotOutcome
{
    return app(ApplyProviderSnapshot::class)->handle(GenerationData::fromArray($payload), $source);
}

/**
 * A pending generation whose metadata Pixelforge will echo back.
 */
function submitted(string $balance = '1.00'): Generation
{
    return createGeneration(fundedUser($balance), ['uuid' => '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10']);
}

function ours(array $overrides = []): array
{
    return ['metadata' => ['generation_id' => '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10'], ...$overrides];
}

function chargesFor(Generation $generation): int
{
    return LedgerEntry::query()->where('generation_id', $generation->id)->where('type', LedgerEntryType::Charge)->count();
}

it('attaches the provider id and the rates the generation is billed at', function () {
    $generation = submitted();

    expect(applySnapshot(generationPayload(ours()), 'create'))->toBe(SnapshotOutcome::Applied);

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Queued)
        ->and($generation->provider_id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
        // jsonb doesn't keep key order, so compare as a map.
        ->and($generation->rates)->toEqual(['input_text_tokens' => '5.00', 'input_image_tokens' => '10.00', 'output_tokens' => '40.00', 'reasoning_tokens' => '12.50'])
        ->and($generation->provider_created_at?->toIso8601ZuluString())->toBe('2026-11-04T14:03:11Z')
        ->and($generation->last_synced_at)->not->toBeNull();
});

it('charges the actual cost plus markup when it succeeds', function () {
    $generation = submitted();
    applySnapshot(generationPayload(ours()));

    applySnapshot(succeededPayload(ours()));

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->provider_cost_nano)->toBe(305_510_000)
        ->and($generation->charge_nano)->toBe(381_887_500)
        ->and([$generation->input_text_tokens, $generation->input_image_tokens, $generation->output_tokens, $generation->reasoning_tokens])->toBe([12, 765, 6450, 3184])
        ->and($generation->billed_on?->toDateString())->toBe('2026-11-04')
        ->and($generation->image_url)->toStartWith('https://pixelforge.promptedit.dev/images/')
        ->and(balanceOf($generation->user))->toBe('0.618112500');
});

it('bills at the rates fixed on the generation, not the snapshot or today\'s price list', function () {
    $generation = submitted();
    applySnapshot(generationPayload(ours()));

    // A later snapshot quoting doubled output rates must not change what this generation costs.
    applySnapshot(succeededPayload(ours(['rates' => ['input_text_tokens' => '5.00', 'input_image_tokens' => '10.00', 'output_tokens' => '80.00', 'reasoning_tokens' => '12.50']])));

    expect($generation->refresh()->provider_cost_nano)->toBe(305_510_000);
});

it('makes a failed generation free', function () {
    $generation = submitted();
    applySnapshot(generationPayload(ours()));

    applySnapshot(failedPayload(ours()));

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->failure_code)->toBe('generation_failed')
        ->and($generation->charge_nano)->toBeNull()
        ->and(chargesFor($generation))->toBe(0)
        ->and(balanceOf($generation->user))->toBe('1.000000000');
});

it('charges once however many times success is reported', function () {
    $generation = submitted();

    $outcomes = [applySnapshot(succeededPayload(ours())), applySnapshot(succeededPayload(ours()), 'poll'), applySnapshot(succeededPayload(ours()), 'create')];

    expect($outcomes)->toBe([SnapshotOutcome::Applied, SnapshotOutcome::Stale, SnapshotOutcome::Stale])
        ->and(chargesFor($generation))->toBe(1)
        ->and(balanceOf($generation->user))->toBe('0.618112500');
});

it('ignores updates that arrive after a later status', function (array $late) {
    $generation = submitted();
    applySnapshot(succeededPayload(ours()));

    expect(applySnapshot($late))->toBe(SnapshotOutcome::Stale);

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->charge_nano)->toBe(381_887_500)
        ->and(chargesFor($generation))->toBe(1);
})->with([
    'processing' => [generationPayload(ours(['status' => 'processing', 'started_at' => '2026-11-04T14:03:13Z']))],
    'queued' => [generationPayload(ours())],
]);

it('never moves processing back to queued, and treats a repeat as old news', function () {
    $generation = submitted();
    applySnapshot(generationPayload(ours(['status' => 'processing'])));

    expect(applySnapshot(generationPayload(ours(['status' => 'processing']))))->toBe(SnapshotOutcome::Stale)
        ->and(applySnapshot(generationPayload(ours())))->toBe(SnapshotOutcome::Stale)
        ->and($generation->refresh()->status)->toBe(GenerationStatus::Processing);
});

it('finds the generation by our uuid when a webhook beats the create response', function () {
    $generation = submitted();

    expect(applySnapshot(succeededPayload(ours())))->toBe(SnapshotOutcome::Applied);

    expect($generation->refresh()->provider_id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
        ->and($generation->status)->toBe(GenerationStatus::Succeeded);
});

it('finds the generation by provider id once it is known, without metadata', function () {
    $generation = submitted();
    applySnapshot(generationPayload(ours()));

    expect(applySnapshot(succeededPayload()))->toBe(SnapshotOutcome::Applied)
        ->and($generation->refresh()->status)->toBe(GenerationStatus::Succeeded);
});

it('leaves unknown generations alone', function () {
    $generation = submitted();
    Log::spy();

    expect(applySnapshot(succeededPayload(['id' => 'gen_someone_else'])))->toBe(SnapshotOutcome::UnknownGeneration)
        ->and($generation->refresh()->status)->toBe(GenerationStatus::Pending);
    Log::shouldHaveReceived('warning')->once();
});

it('refuses metadata that points at a generation with a different provider id', function () {
    $generation = submitted();
    applySnapshot(generationPayload(ours()));
    Log::spy();

    expect(applySnapshot(succeededPayload(ours(['id' => 'gen_impostor']))))->toBe(SnapshotOutcome::UnknownGeneration)
        ->and($generation->refresh()->status)->toBe(GenerationStatus::Queued)
        ->and(chargesFor($generation))->toBe(0);
    Log::shouldHaveReceived('critical')->once();
});

it('keeps the first outcome and raises the alarm when Pixelforge contradicts it', function () {
    $generation = submitted();
    applySnapshot(failedPayload(ours()));
    Log::spy();

    expect(applySnapshot(succeededPayload(ours())))->toBe(SnapshotOutcome::Stale)
        ->and($generation->refresh()->status)->toBe(GenerationStatus::Failed)
        ->and(balanceOf($generation->user))->toBe('1.000000000');
    Log::shouldHaveReceived('critical')->once();
});

it('bills on the UTC day the generation completed', function () {
    $generation = submitted();

    applySnapshot(succeededPayload(ours(['completed_at' => '2026-11-05T00:30:00+01:00'])));

    expect($generation->refresh()->billed_on?->toDateString())->toBe('2026-11-04');
});
