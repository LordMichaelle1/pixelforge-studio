<?php

namespace App\Jobs;

use App\Actions\ApplyProviderSnapshot;
use App\Models\Generation;
use App\Pixelforge\ErrorCode;
use App\Pixelforge\PixelforgeApiException;
use App\Pixelforge\PixelforgeClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Log;

/**
 * Reads a generation from Pixelforge and applies it, for when webhooks are late or never come.
 * It goes through the same applier as webhooks, so a poll and a webhook reporting the same
 * result settle once.
 */
final class SyncGeneration implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public Generation $generation)
    {
        $this->onQueue('provider');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 60];
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RateLimited('pixelforge')];
    }

    public function handle(PixelforgeClient $client, ApplyProviderSnapshot $apply): void
    {
        $generation = $this->generation->fresh();

        if ($generation === null || $generation->provider_id === null || $generation->status->isTerminal()) {
            return;
        }

        try {
            $snapshot = $client->getGeneration($generation->provider_id);
        } catch (PixelforgeApiException $e) {
            $this->handleError($generation, $e);

            return;
        }

        $apply->handle($snapshot, 'poll');
    }

    private function handleError(Generation $generation, PixelforgeApiException $e): void
    {
        if (in_array($e->errorCode, [ErrorCode::RateLimitExceeded, ErrorCode::ConcurrencyLimitExceeded], true)) {
            $this->release($e->retryAfter ?? 5);

            return;
        }

        if ($e->errorCode === ErrorCode::NotFound) {
            // Pixelforge accepted it, so a 404 means a different key or account is configured now. Retrying
            // won't help; back off until the next sweep and make noise, since the hold stays reserved.
            Log::critical('Pixelforge no longer knows a generation it accepted.', [
                'generation_id' => $generation->id,
                'provider_id' => $generation->provider_id,
            ]);
            $generation->forceFill(['last_synced_at' => now()])->save();

            return;
        }

        throw $e; // 5xx and anything unexpected: let the queue back off and retry.
    }
}
