<?php

use App\Jobs\ProcessWebhookEvent;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\Queue;

function storedEvent(string $id, int $minutesAgo, bool $processed = false): WebhookEvent
{
    return WebhookEvent::query()->create([
        'event_id' => $id,
        'type' => 'generation.succeeded',
        'payload' => '{}',
        'received_at' => now()->subMinutes($minutesAgo),
        'processed_at' => $processed ? now() : null,
        'outcome' => $processed ? 'applied' : null,
    ]);
}

it('re-queues unprocessed events between five minutes and an hour old', function () {
    Queue::fake();
    $due = storedEvent('evt_due', 10);
    storedEvent('evt_fresh', 2);
    storedEvent('evt_ancient', 90);
    storedEvent('evt_done', 10, processed: true);

    $this->artisan('webhooks:retry-unprocessed')->assertSuccessful();

    Queue::assertPushed(ProcessWebhookEvent::class, 1);
    Queue::assertPushed(ProcessWebhookEvent::class, fn (ProcessWebhookEvent $job) => $job->event->is($due));
});
