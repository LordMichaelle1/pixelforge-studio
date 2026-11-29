<?php

use App\Actions\ApplyProviderSnapshot;
use App\Enums\GenerationStatus;
use App\Enums\LedgerEntryType;
use App\Enums\WebhookOutcome;
use App\Jobs\ProcessWebhookEvent;
use App\Models\LedgerEntry;
use App\Models\WebhookEvent;
use App\Pixelforge\Data\GenerationData;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Needs the pcntl extension.');
    }

    Queue::fake();
    fakePricing();
});

it('charges once when workers process one success event at the same moment', function () {
    $generation = createGeneration(fundedUser('1.00'), ['uuid' => '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10']);
    $generation->forceFill(['status' => GenerationStatus::Queued, 'provider_id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K', 'rates' => generationPayload()['rates']])->save();
    $event = WebhookEvent::query()->create([
        'event_id' => 'evt_1',
        'type' => 'generation.succeeded',
        'payload' => json_encode(['id' => 'evt_1', 'type' => 'generation.succeeded', 'data' => ['object' => succeededPayload()]]),
        'received_at' => now(),
    ]);

    $results = race(5, function () use ($event): string {
        app()->call([new ProcessWebhookEvent($event), 'handle']);

        return 'ok';
    });

    expect($results)->toBe(array_fill(0, 5, 'ok'))
        ->and(LedgerEntry::query()->where('type', LedgerEntryType::Charge)->count())->toBe(1)
        ->and($event->refresh()->outcome)->toBe(WebhookOutcome::Applied)
        ->and(balanceOf($generation->user))->toBe('0.618112500');
    $this->artisan('ledger:verify')->assertSuccessful();
});

it('charges once when a webhook and the poller report success at the same moment', function () {
    $generation = createGeneration(fundedUser('1.00'), ['uuid' => '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10']);
    $generation->forceFill(['status' => GenerationStatus::Processing, 'provider_id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K', 'rates' => generationPayload()['rates']])->save();

    $results = race(4, fn (int $i): string => app(ApplyProviderSnapshot::class)
        ->handle(GenerationData::fromArray(succeededPayload()), $i % 2 === 0 ? 'webhook' : 'poll')->value);

    $outcomes = array_count_values($results);
    ksort($outcomes);

    expect($outcomes)->toBe(['applied' => 1, 'stale' => 3])
        ->and(LedgerEntry::query()->where('type', LedgerEntryType::Charge)->count())->toBe(1);
});
