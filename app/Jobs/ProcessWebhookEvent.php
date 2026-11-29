<?php

namespace App\Jobs;

use App\Accounts\WebhookPayloadRedactor;
use App\Actions\ApplyProviderSnapshot;
use App\Enums\WebhookOutcome;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Pixelforge\Data\GenerationData;
use App\Pixelforge\InvalidProviderResponse;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Applies one stored webhook event.
 *
 * Not ShouldBeUnique on purpose: if a request died after taking a unique lock but before queueing, the lock
 * would block every redelivery. The event row lock below is the exactly-once guarantee instead.
 */
final class ProcessWebhookEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public WebhookEvent $event)
    {
        $this->onQueue('webhooks');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(ApplyProviderSnapshot $apply): void
    {
        DB::transaction(function () use ($apply): void {
            // A second worker with the same event waits here, then sees processed_at set.
            $event = WebhookEvent::query()->lockForUpdate()->find($this->event->id);

            if ($event === null || $event->processed_at !== null) {
                return;
            }

            // Marked in the same transaction as the generation change: it can't be applied and then forgotten.
            $event->forceFill([
                'outcome' => $this->apply($event, $apply),
                'processed_at' => now(),
            ]);

            // A late redelivery for a deleted account still carries the prompt. Don't keep it.
            if ($this->ownerDeletedTheirAccount($event)) {
                $event->payload = WebhookPayloadRedactor::redact($event->payload);
            }

            $event->save();
        });
    }

    private function ownerDeletedTheirAccount(WebhookEvent $event): bool
    {
        return $event->provider_generation_id !== null && Generation::query()
            ->where('provider_id', $event->provider_generation_id)
            ->whereHas('user', fn (Builder $user) => $user->whereNotNull('anonymised_at'))
            ->exists();
    }

    private function apply(WebhookEvent $event, ApplyProviderSnapshot $apply): WebhookOutcome
    {
        $payload = json_decode($event->payload, true);
        $object = is_array($payload) ? ($payload['data']['object'] ?? null) : null;

        try {
            $snapshot = GenerationData::fromArray(is_array($object) ? $object : []);
        } catch (InvalidProviderResponse $e) {
            // Retrying the same bytes can't help. Polling reads the generation fresh and will settle it.
            Log::error('Pixelforge webhook carried an unreadable generation.', ['event_id' => $event->event_id, 'error' => $e->getMessage()]);

            return WebhookOutcome::InvalidPayload;
        }

        return WebhookOutcome::fromSnapshot($apply->handle($snapshot, 'webhook'));
    }
}
