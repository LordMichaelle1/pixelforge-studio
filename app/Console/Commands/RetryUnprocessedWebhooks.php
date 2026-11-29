<?php

namespace App\Console\Commands;

use App\Jobs\ProcessWebhookEvent;
use App\Models\WebhookEvent;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('webhooks:retry-unprocessed')]
#[Description('Re-queue stored webhook events whose processing job was lost or ran out of tries')]
final class RetryUnprocessedWebhooks extends Command
{
    public function handle(): int
    {
        // Younger than 5 minutes: the original job may still be retrying. Older than an hour: polling has
        // long since read the generation, and the event is kept only as a record.
        $events = WebhookEvent::query()
            ->whereNull('processed_at')
            ->whereBetween('received_at', [now()->subHour(), now()->subMinutes(5)])
            ->orderBy('id')
            ->get();

        $events->each(fn (WebhookEvent $event) => ProcessWebhookEvent::dispatch($event));

        $this->components->info("Re-queued {$events->count()} webhook event(s).");

        return self::SUCCESS;
    }
}
