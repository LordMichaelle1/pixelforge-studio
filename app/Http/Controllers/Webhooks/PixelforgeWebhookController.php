<?php

namespace App\Http\Controllers\Webhooks;

use App\Enums\WebhookOutcome;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessWebhookEvent;
use App\Models\WebhookEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Stores a signed event once and queues it. Pixelforge needs a 2xx within 10 seconds, so nothing slow
 * happens here; deliveries are at least once and in any order, which the job and the applier handle.
 */
final class PixelforgeWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $body = $request->getContent();
        $payload = json_decode($body, true);

        if (! is_array($payload) || ! is_string($payload['id'] ?? null) || ! str_starts_with($payload['id'], 'evt_') || ! is_string($payload['type'] ?? null)) {
            // Signed by Pixelforge yet unreadable: a provider bug. Retrying won't help, but a 2xx would hide it.
            Log::error('Signed Pixelforge webhook without an event id or type.', ['bytes' => strlen($body)]);

            return response()->json(['error' => 'Malformed event.'], 400);
        }

        $actionable = in_array($payload['type'], WebhookEvent::GENERATION_TYPES, true);
        $generationId = $payload['data']['object']['id'] ?? null;
        $attempt = $request->header('Pixelforge-Delivery-Attempt');

        // Insert-or-fetch on the unique event id, so two simultaneous deliveries of one event make one row.
        $event = WebhookEvent::query()->createOrFirst(['event_id' => $payload['id']], [
            'type' => $payload['type'],
            'provider_generation_id' => is_string($generationId) ? $generationId : null,
            'delivery_attempt' => is_numeric($attempt) ? (int) $attempt : null,
            'payload' => $body,
            'received_at' => now(),
            // ping and unknown types are acknowledged and closed straight away.
            'processed_at' => $actionable ? null : now(),
            'outcome' => $actionable ? null : WebhookOutcome::Ignored,
        ]);

        // Also re-queue a duplicate whose first job never finished; the job is safe to run twice.
        if ($event->processed_at === null) {
            ProcessWebhookEvent::dispatch($event);
        }

        return response()->json(['received' => true], $event->wasRecentlyCreated ? 202 : 200);
    }
}
