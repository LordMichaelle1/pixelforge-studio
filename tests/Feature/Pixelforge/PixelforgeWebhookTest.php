<?php

use App\Enums\GenerationStatus;
use App\Enums\LedgerEntryType;
use App\Enums\WebhookOutcome;
use App\Jobs\ProcessWebhookEvent;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\WebhookEvent;
use App\Pixelforge\Signature;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

const GEN_UUID = '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10';

beforeEach(fn () => fakePricing());

/**
 * A generation Pixelforge has accepted (queued), held at 0.467343750 from a 1.00 balance.
 */
function acceptedGeneration(): Generation
{
    // The submit job is faked while creating; webhook jobs then run for real on the sync queue.
    $generation = withQueueFaked(fn () => createGeneration(fundedUser('1.00'), ['uuid' => GEN_UUID]));
    $generation->forceFill(['status' => GenerationStatus::Queued, 'provider_id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K', 'rates' => generationPayload()['rates']])->save();

    return $generation;
}

function withUuid(array $payload): array
{
    return [...$payload, 'metadata' => ['generation_id' => GEN_UUID]];
}

function charges(): int
{
    return LedgerEntry::query()->where('type', LedgerEntryType::Charge)->count();
}

it('settles a generation from a signed succeeded event', function () {
    $generation = acceptedGeneration();

    deliverWebhook($this, 'evt_1', 'generation.succeeded', withUuid(succeededPayload()))->assertStatus(202);

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->charge_nano)->toBe(381_887_500)
        ->and(balanceOf($generation->user))->toBe('0.618112500');

    $event = WebhookEvent::query()->sole();
    expect($event->event_id)->toBe('evt_1')
        ->and($event->provider_generation_id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
        ->and($event->delivery_attempt)->toBe(1)
        ->and($event->outcome)->toBe(WebhookOutcome::Applied)
        ->and($event->processed_at)->not->toBeNull();
});

it('returns a failed generation\'s hold', function () {
    $generation = acceptedGeneration();

    deliverWebhook($this, 'evt_1', 'generation.failed', withUuid(failedPayload()))->assertStatus(202);

    expect($generation->refresh()->status)->toBe(GenerationStatus::Failed)
        ->and(balanceOf($generation->user))->toBe('1.000000000');
});

it('charges once when the same event is delivered twice', function () {
    $generation = acceptedGeneration();

    deliverWebhook($this, 'evt_1', 'generation.succeeded', withUuid(succeededPayload()))->assertStatus(202);
    deliverWebhook($this, 'evt_1', 'generation.succeeded', withUuid(succeededPayload()), attempt: 2)->assertOk();

    expect(WebhookEvent::count())->toBe(1)
        ->and(charges())->toBe(1)
        ->and(balanceOf($generation->user))->toBe('0.618112500');
});

it('charges once when two different events both report success', function () {
    $generation = acceptedGeneration();

    deliverWebhook($this, 'evt_1', 'generation.succeeded', withUuid(succeededPayload()));
    deliverWebhook($this, 'evt_resent', 'generation.succeeded', withUuid(succeededPayload()));

    expect(charges())->toBe(1)
        ->and(WebhookEvent::query()->where('event_id', 'evt_resent')->sole()->outcome)->toBe(WebhookOutcome::Stale)
        ->and(balanceOf($generation->user))->toBe('0.618112500');
});

it('ignores a processing event that arrives after success', function () {
    $generation = acceptedGeneration();

    deliverWebhook($this, 'evt_2', 'generation.succeeded', withUuid(succeededPayload()));
    deliverWebhook($this, 'evt_1', 'generation.processing', withUuid(generationPayload(['status' => 'processing', 'started_at' => '2026-11-04T14:03:13Z'])), attempt: 3);

    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->charge_nano)->toBe(381_887_500)
        ->and(WebhookEvent::query()->where('event_id', 'evt_1')->sole()->outcome)->toBe(WebhookOutcome::Stale);
});

it('handles success arriving before the create response returns', function () {
    $generation = withQueueFaked(fn () => createGeneration(fundedUser('1.00'), ['uuid' => GEN_UUID]));

    // The webhook lands while our POST is still in flight: the row is pending with no provider id yet.
    deliverWebhook($this, 'evt_1', 'generation.succeeded', withUuid(succeededPayload()))->assertStatus(202);

    // Then the POST response arrives, still saying queued.
    Http::fake(['pixelforge.test/v1/generations' => Http::response(withUuid(generationPayload()), 202)]);
    app()->call([new SubmitGeneration($generation), 'handle']);

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->provider_id)->toBe('gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K')
        ->and(charges())->toBe(1)
        ->and(balanceOf($generation->user))->toBe('0.618112500');
});

it('rejects anything not signed by Pixelforge, and stores nothing', function (Closure $signature) {
    $generation = acceptedGeneration();
    Log::spy();
    Queue::fake();

    deliverWebhook($this, 'evt_1', 'generation.succeeded', withUuid(succeededPayload()), signature: $signature())->assertUnauthorized();

    expect(WebhookEvent::count())->toBe(0)
        ->and($generation->refresh()->status)->toBe(GenerationStatus::Queued);
    Queue::assertNothingPushed();
    Log::shouldHaveReceived('warning')->once();
})->with([
    'no signature' => [fn () => ''],
    'wrong secret' => [fn () => (new Signature('whsec_attacker', 300))->sign('{}', now()->getTimestamp())],
    'signature for another body' => [fn () => app(Signature::class)->sign('{"id":"evt_1"}', now()->getTimestamp())],
    'garbage' => [fn () => 't=abc,v1=xyz'],
]);

it('rejects a replay of a once-valid delivery after the tolerance', function () {
    acceptedGeneration();
    $body = json_encode(['id' => 'evt_1', 'type' => 'generation.succeeded', 'data' => ['object' => withUuid(succeededPayload())]]);
    $captured = app(Signature::class)->sign($body, now()->getTimestamp());

    $this->travel(6)->minutes();

    postSignedWebhook($this, $body, $captured)->assertUnauthorized();
    expect(WebhookEvent::count())->toBe(0);
});

it('rejects every webhook when no secret is configured', function () {
    acceptedGeneration();
    $body = json_encode(['id' => 'evt_1', 'type' => 'generation.succeeded', 'data' => ['object' => withUuid(succeededPayload())]]);
    $signature = (new Signature('', 300))->sign($body, now()->getTimestamp());
    config(['pixelforge.webhook_secret' => '']);

    postSignedWebhook($this, $body, $signature)->assertUnauthorized();
});

it('acknowledges ping and unknown event types without acting on them', function (string $type) {
    Queue::fake();

    deliverWebhook($this, 'evt_1', $type, [])->assertStatus(202);

    $event = WebhookEvent::query()->sole();
    expect($event->outcome)->toBe(WebhookOutcome::Ignored)
        ->and($event->processed_at)->not->toBeNull();
    Queue::assertNothingPushed();
})->with(['ping', 'generation.queued', 'invoice.paid']);

it('closes events for generations that are not ours', function () {
    deliverWebhook($this, 'evt_1', 'generation.succeeded', succeededPayload(['id' => 'gen_elsewhere']))->assertStatus(202);

    expect(WebhookEvent::query()->sole()->outcome)->toBe(WebhookOutcome::UnknownGeneration);
});

it('closes a signed event whose generation cannot be read, and leaves the money alone', function () {
    $generation = acceptedGeneration();
    Log::spy();

    deliverWebhook($this, 'evt_1', 'generation.succeeded', withUuid(succeededPayload(['usage' => null])))->assertStatus(202);

    expect(WebhookEvent::query()->sole()->outcome)->toBe(WebhookOutcome::InvalidPayload)
        ->and($generation->refresh()->status)->toBe(GenerationStatus::Queued)
        ->and(balanceOf($generation->user))->toBe('0.532656250');
    Log::shouldHaveReceived('error')->once();
});

it('answers 400 to a signed body that is not an event', function (string $body) {
    Log::spy();

    postSignedWebhook($this, $body)->assertStatus(400);

    expect(WebhookEvent::count())->toBe(0);
})->with([
    'not JSON' => ['hello'],
    'no id' => ['{"type":"ping"}'],
    'id is not an event id' => ['{"id":"gen_1","type":"ping"}'],
    'no type' => ['{"id":"evt_1"}'],
]);

it('re-queues a duplicate whose first job has not finished, but not a processed one', function () {
    Queue::fake();

    deliverWebhook($this, 'evt_1', 'generation.succeeded', withUuid(succeededPayload()))->assertStatus(202);
    deliverWebhook($this, 'evt_1', 'generation.succeeded', withUuid(succeededPayload()), attempt: 2)->assertOk();
    Queue::assertPushedOn('webhooks', ProcessWebhookEvent::class);
    Queue::assertPushed(ProcessWebhookEvent::class, 2);

    WebhookEvent::query()->update(['processed_at' => now(), 'outcome' => 'applied']);
    deliverWebhook($this, 'evt_1', 'generation.succeeded', withUuid(succeededPayload()), attempt: 3)->assertOk();
    Queue::assertPushed(ProcessWebhookEvent::class, 2);
});

it('processes an event once even if its job runs twice', function () {
    $generation = acceptedGeneration();
    Queue::fake();
    deliverWebhook($this, 'evt_1', 'generation.succeeded', withUuid(succeededPayload()));
    $event = WebhookEvent::query()->sole();

    app()->call([new ProcessWebhookEvent($event), 'handle']);
    $firstProcessedAt = $event->refresh()->processed_at;
    $this->travel(1)->minutes();
    app()->call([new ProcessWebhookEvent($event), 'handle']);

    expect($event->refresh()->processed_at?->equalTo($firstProcessedAt))->toBeTrue()
        ->and($event->outcome)->toBe(WebhookOutcome::Applied)
        ->and(charges())->toBe(1)
        ->and(balanceOf($generation->user))->toBe('0.618112500');
});

it('never needs a session or CSRF token', function () {
    deliverWebhook($this, 'evt_1', 'ping', [])->assertStatus(202)->assertCookieMissing('laravel_session');
});
